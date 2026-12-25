<?php

namespace App\Services\Storefront;

use App\Models\Shop;
use App\Services\Catalog\ProductCatalog;
use App\Services\FlashSales\FlashSales;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use stdClass;

/**
 * Chi tiết sản phẩm công khai và sản phẩm liên quan (SCRUM-78).
 *
 * Chỉ trả sản phẩm đủ điều kiện bán theo ProductCatalog::listed() và chỉ các biến thể đang bán
 * (ACTIVE, giá > 0). Không bao giờ trả giá vốn, số lượng giữ/đã bán hay ngưỡng tồn.
 */
class ProductDetail
{
    public const RELATED_LIMIT = 12;

    public function __construct(private ProductCatalog $catalog, private PublicStorefront $storefront) {}

    /** @return array<string, mixed> */
    public function show(string $slug): array
    {
        $categories = $this->catalog->categories();
        $product = $this->find($slug, $categories);
        $variants = $this->variants($product->id);
        $cheapest = $variants->first();
        $highest = $variants->max(fn (array $variant) => (float) $variant['price']);
        $shop = Shop::query()->whereKey($product->shop_id)->firstOrFail();
        $brand = $product->brand_id === null ? null
            : DB::table('brands')->where('id', $product->brand_id)->first(['id', 'name', 'slug', 'logo_url']);

        return [
            'id' => $product->id,
            'name' => $product->name,
            'slug' => $product->slug,
            'description' => $product->description,
            'thumbnailUrl' => $product->thumbnail_url,
            'isFeatured' => (bool) $product->is_featured,
            'ratingAverage' => $this->money($product->rating_average),
            'ratingCount' => (int) $product->rating_count,
            'price' => $cheapest['price'] ?? null,
            'comparePrice' => $cheapest['comparePrice'] ?? null,
            'priceMax' => $highest === null ? null : $this->money($highest),
            'availableStock' => $variants->sum('availableStock'),
            'categoryTrail' => $this->categoryTrail($product->category_id, $categories),
            'brand' => $brand === null ? null : [
                'id' => $brand->id, 'name' => $brand->name, 'slug' => $brand->slug, 'logoUrl' => $brand->logo_url,
            ],
            'shop' => $this->storefront->shop($shop),
            'tags' => $this->tags($product->id),
            'media' => $this->media($product->id),
            'options' => $this->options($product->id, $variants->pluck('values')),
            'variants' => $variants->values()->all(),
        ];
    }

    /**
     * Sản phẩm đang bán khác cùng danh mục, nổi bật trước rồi mới nhất.
     *
     * @return array<int, array<string, mixed>>
     */
    public function related(string $slug): array
    {
        $categories = $this->catalog->categories();
        $product = $this->find($slug, $categories);

        if ($product->category_id === null) {
            return [];
        }

        return $this->storefront->relatedTo($product->id, $product->category_id, self::RELATED_LIMIT, $categories);
    }

    /** @param Collection<int, stdClass> $categories */
    private function find(string $slug, Collection $categories): stdClass
    {
        $product = $this->catalog->listed($categories)->where('products.slug', $slug)->first([
            'products.id', 'products.name', 'products.slug', 'products.description', 'products.thumbnail_url',
            'products.is_featured', 'products.rating_average', 'products.rating_count',
            'products.category_id', 'products.brand_id', 'products.shop_id',
        ]);
        abort_if($product === null, 404, 'Không tìm thấy sản phẩm.');

        return $product;
    }

    /**
     * Biến thể đang bán, kèm giá trị thuộc tính theo đúng thứ tự thuộc tính và tồn có thể bán.
     *
     * @return Collection<int, array{id: string, sku: string, price: string, comparePrice: string|null, availableStock: int, values: list<string>, mediaId: string|null, flashSale?: array<string, mixed>}>
     */
    private function variants(string $product): Collection
    {
        $rows = DB::table('product_variants as v')->leftJoin('inventories as i', 'i.variant_id', '=', 'v.id')
            ->where('v.product_id', $product)->where('v.status', 'ACTIVE')->where('v.price', '>', 0)
            ->orderBy('v.price')->orderBy('v.sku')->orderBy('v.id')
            ->get(['v.id', 'v.sku', 'v.price', 'v.compare_price', 'v.primary_media_id', 'i.quantity', 'i.reserved_quantity']);
        $values = DB::table('variant_option_values as m')
            ->join('product_option_values as ov', 'ov.id', '=', 'm.option_value_id')
            ->join('product_options as o', 'o.id', '=', 'ov.product_option_id')
            ->whereIn('m.variant_id', $rows->pluck('id'))
            ->orderBy('o.sort_order')->orderBy('o.id')
            ->get(['m.variant_id', 'ov.value'])->groupBy('variant_id');
        $media = DB::table('product_media')->where('product_id', $product)->pluck('id')->flip();
        $flashes = app(FlashSales::class)->previews($rows->pluck('id')->all());

        return $rows->map(fn (stdClass $variant) => [
            'id' => (string) $variant->id,
            'sku' => (string) $variant->sku,
            'price' => $this->money($variant->price),
            'comparePrice' => $variant->compare_price === null ? null : $this->money($variant->compare_price),
            // Tồn có thể bán = quantity - reserved_quantity, không âm; chưa có dòng tồn kho thì bằng 0.
            'availableStock' => max(0, (int) $variant->quantity - (int) $variant->reserved_quantity),
            'values' => array_values($values->get($variant->id, collect())->map(fn (stdClass $row) => (string) $row->value)->all()),
            'mediaId' => is_string($variant->primary_media_id) && $media->has($variant->primary_media_id) ? $variant->primary_media_id : null,
            ...(isset($flashes[$variant->id]) ? ['flashSale' => $flashes[$variant->id]] : []),
        ])->values();
    }

    /**
     * Thuộc tính và các giá trị có ít nhất một biến thể đang bán dùng tới, giữ thứ tự người bán đã đặt.
     *
     * @param  Collection<int, list<string>>  $variantValues  giá trị của từng biến thể đang bán
     * @return list<array{name: string, values: list<string>}>
     */
    private function options(string $product, Collection $variantValues): array
    {
        $options = DB::table('product_options')->where('product_id', $product)
            ->orderBy('sort_order')->orderBy('id')->get(['id', 'name']);
        $values = DB::table('product_option_values')->whereIn('product_option_id', $options->pluck('id'))
            ->orderBy('sort_order')->orderBy('id')->get(['product_option_id', 'value'])->groupBy('product_option_id');

        $result = [];
        foreach ($options->values() as $index => $option) {
            $used = $variantValues->map(fn (array $selected) => $selected[$index] ?? null)->all();
            $result[] = [
                'name' => (string) $option->name,
                'values' => array_values($values->get($option->id, collect())
                    ->map(fn (stdClass $row) => (string) $row->value)->filter(fn (string $value) => in_array($value, $used, true))->all()),
            ];
        }

        return $result;
    }

    /** @return list<array{id: string, type: string, url: string, isCover: bool}> */
    private function media(string $product): array
    {
        return array_values(DB::table('product_media')->where('product_id', $product)
            ->orderByDesc('is_cover')->orderBy('sort_order')->orderBy('id')
            ->get(['id', 'media_type', 'is_cover'])
            ->map(fn (stdClass $media) => [
                'id' => (string) $media->id,
                'type' => $media->media_type === 'video' ? 'video' : 'image',
                // Ảnh/video sản phẩm luôn đi qua route có kiểm tra quyền xem (ProductMediaController).
                'url' => route('product-media', $media->id, false),
                'isCover' => (bool) $media->is_cover,
            ])->all());
    }

    /** @return list<array{id: string, name: string, slug: string}> */
    private function tags(string $product): array
    {
        return array_values(DB::table('product_tags as t')->join('product_tag_mappings as m', 'm.tag_id', '=', 't.id')
            ->where('m.product_id', $product)->where('t.status', 'ACTIVE')
            ->orderBy('t.sort_order')->orderBy('t.name')->orderBy('t.id')
            ->get(['t.id', 't.name', 't.slug'])
            ->map(fn (stdClass $tag) => $this->ref($tag))->all());
    }

    /**
     * Danh mục từ gốc tới danh mục của sản phẩm, cho breadcrumb.
     *
     * @param  Collection<int, stdClass>  $categories  cây từ ProductCatalog::categories(), mỗi mục có path
     * @return list<array{id: string, name: string, slug: string}>
     */
    private function categoryTrail(?string $category, Collection $categories): array
    {
        $byId = $categories->keyBy('id');
        $path = $category === null ? null : $byId->get($category)?->path;
        $trail = [];

        foreach (is_array($path) ? $path : [] as $id) {
            $item = $byId->get($id);
            if ($item !== null) {
                $trail[] = $this->ref($item);
            }
        }

        return $trail;
    }

    /** @return array{id: string, name: string, slug: string} */
    private function ref(stdClass $row): array
    {
        return ['id' => (string) $row->id, 'name' => (string) $row->name, 'slug' => (string) $row->slug];
    }

    private function money(mixed $value): string
    {
        return number_format((float) $value, 2, '.', '');
    }
}
