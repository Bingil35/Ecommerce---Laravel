<?php

namespace App\Services\Catalog;

use App\Enums\CatalogSection;
use App\Models\Shop;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use stdClass;

class ProductCatalog
{
    public function owned(Shop $shop): Builder
    {
        return DB::table('products')->where('shop_id', $shop->id)->where('products.status', '<>', 'ARCHIVED');
    }

    /**
     * Điều kiện hiển thị công khai duy nhất, dùng cho mọi API /api/public/* và ảnh sản phẩm: sản phẩm đang bán,
     * shop mở bán, danh mục (cả nhánh cha) và thương hiệu (nếu có) đang bật, còn ít nhất một biến thể đang bán.
     *
     * @param  Collection<int, stdClass>|null  $categories  cây từ categories(), truyền vào nếu đã có
     */
    public function listed(?Collection $categories = null): Builder
    {
        $categories ??= $this->categories();

        return DB::table('products')->where('products.status', 'ACTIVE')
            ->whereIn('products.shop_id', Shop::query()->openForSales()->select('id'))
            ->where(fn (Builder $q) => $q->whereNull('products.category_id')->orWhereIn('products.category_id', $categories->pluck('id')))
            ->where(fn (Builder $q) => $q->whereNull('products.brand_id')
                ->orWhereIn('products.brand_id', DB::table('brands')->where('status', 'ACTIVE')->select('id')))
            ->whereExists(fn (Builder $q) => $this->sellableVariants($q->from('product_variants as v'), 'v'));
    }

    /**
     * Biến thể đang bán của sản phẩm ở truy vấn ngoài: ACTIVE và có giá. Chỉ biến thể này được tính giá công khai.
     */
    public function sellableVariants(Builder $query, string $alias): Builder
    {
        return $query->whereColumn("$alias.product_id", 'products.id')
            ->where("$alias.status", 'ACTIVE')->where("$alias.price", '>', 0);
    }

    public function visible(string $product): bool
    {
        return $this->listed()->where('products.id', $product)->exists();
    }

    /**
     * @param  Collection<int, string>  $variantIds
     * @return Collection<string, list<array{name: string, value: string}>>
     */
    public function variantOptions(Collection $variantIds): Collection
    {
        return DB::table('variant_option_values as m')
            ->join('product_option_values as ov', 'ov.id', '=', 'm.option_value_id')
            ->join('product_options as o', 'o.id', '=', 'ov.product_option_id')
            ->whereIn('m.variant_id', $variantIds)
            ->orderBy('o.sort_order')->orderBy('o.id')->orderBy('ov.sort_order')->orderBy('ov.id')
            ->get(['m.variant_id', 'o.name', 'ov.value'])->groupBy('variant_id')
            ->map(fn (Collection $options) => array_values($options
                ->map(fn (stdClass $option) => ['name' => (string) $option->name, 'value' => (string) $option->value])->all()));
    }

    /** @param list<string> $products */
    public function assertReady(array $products): void
    {
        $sellable = DB::table('product_variants')->where('status', 'ACTIVE')->where('price', '>', 0)->where('sku', '<>', '');
        $unpriced = DB::table('product_variants')->where('status', '<>', 'ARCHIVED')->where('price', '<=', 0);
        $ready = DB::table('products')->whereIn('id', $products)
            ->whereIn('category_id', $this->categories()->pluck('id'))
            ->whereIn('id', $sellable->select('product_id'))
            ->whereNotIn('id', $unpriced->select('product_id'))
            ->where(fn (Builder $q) => $q->whereNull('brand_id')->orWhereIn('brand_id', DB::table('brands')->where('status', 'ACTIVE')->select('id')))
            ->count();
        if ($ready !== count($products)) {
            throw ValidationException::withMessages(['status' => 'Cần danh mục hoạt động, thương hiệu hợp lệ, giá bán lớn hơn 0 cho mọi biến thể và ít nhất một biến thể đang bật có SKU.']);
        }
    }

    public function summary(Builder $products): Builder
    {
        return $products->leftJoin('product_media as cover', function ($join) {
            $join->on('cover.product_id', '=', 'products.id')->where('cover.is_cover', true);
        })->select('products.id', 'products.name', 'products.slug', 'products.status', 'products.revision', 'products.review_note', 'cover.id as cover_id')
            ->selectSub(DB::table('product_variants')->whereColumn('product_id', 'products.id')
                ->where('status', '<>', 'ARCHIVED')->selectRaw('count(*)'), 'variant_count')
            ->orderByDesc('products.updated_at')->orderBy('products.id');
    }

    public function details(stdClass $product): stdClass
    {
        $options = DB::table('product_options')->where('product_id', $product->id)->orderBy('sort_order')->get(['id', 'name']);
        $values = DB::table('product_option_values')->whereIn('product_option_id', $options->pluck('id'))->orderBy('sort_order')->get();
        $grouped = $values->groupBy('product_option_id');
        $product->options = $options->map(fn ($o) => ['name' => $o->name, 'values' => $grouped->get($o->id, collect())->pluck('value')]);
        $variants = DB::table('product_variants as v')->join('inventories as i', 'i.variant_id', '=', 'v.id')
            ->where('v.product_id', $product->id)->where('v.status', '<>', 'ARCHIVED')->orderBy('v.sku')
            ->get(['v.id', 'v.sku', 'v.status', 'v.price', 'v.compare_price as compare_at_price', 'i.quantity as stock', 'i.reserved_quantity', 'i.sold_quantity']);
        $selections = DB::table('variant_option_values as m')
            ->join('product_option_values as v', 'v.id', '=', 'm.option_value_id')
            ->join('product_options as o', 'o.id', '=', 'v.product_option_id')
            ->whereIn('m.variant_id', $variants->pluck('id'))->orderBy('o.sort_order')
            ->get(['m.variant_id', 'v.value'])->groupBy('variant_id');
        foreach ($variants as $variant) {
            $variant->values = $selections->get($variant->id, collect())->pluck('value');
        }
        $product->variants = $variants;
        $product->media = DB::table('product_media')->where('product_id', $product->id)
            ->orderBy('sort_order')->get(['id', 'media_type as type', 'is_cover']);

        return $product;
    }

    /** @return Collection<int, stdClass> */
    public function categories(): Collection
    {
        // Chỉ đi từ gốc qua các mục đang bật, giữ thứ tự trong từng nhóm anh em.
        $children = CatalogSection::Categories->ordered()->where('status', 'ACTIVE')
            ->get(['id', 'parent_id', 'name', 'slug', 'image_url'])->groupBy('parent_id');
        $ordered = [];
        $stack = $children->get('', collect())->reverse()->all();
        while ($item = array_pop($stack)) {
            $item->path = [...($ordered[$item->parent_id]->path ?? []), $item->id];
            $ordered[$item->id] = $item;
            foreach ($children->get($item->id, collect())->reverse() as $child) {
                $stack[] = $child;
            }
        }

        return collect(array_values($ordered));
    }
}
