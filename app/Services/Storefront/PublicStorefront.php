<?php

namespace App\Services\Storefront;

use App\Enums\CatalogSection;
use App\Models\Shop;
use App\Services\Catalog\ProductCatalog;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder as EloquentBuilder;
use Illuminate\Database\Query\Builder;
use Illuminate\Pagination\LengthAwarePaginator as Paginator;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use stdClass;

/** @phpstan-import-type SearchFilters from ProductSearch */
class PublicStorefront
{
    private const HOME_LIMIT = 8;

    public function __construct(private ProductCatalog $catalog, private ProductSearch $search) {}

    /** @return array<string, mixed> */
    public function home(): array
    {
        $categories = $this->catalog->categories();
        $products = $this->products($categories)->limit(self::HOME_LIMIT);

        return [
            'categories' => $this->tree($categories),
            'brands' => $this->brands(),
            'banners' => $this->banners(),
            'shops' => Shop::query()->openForSales()->orderByDesc('followers_count')->orderByDesc('rating_average')
                ->orderBy('shop_name')->orderBy('id')->limit(self::HOME_LIMIT)->get()->map($this->shop(...))->all(),
            'featuredProducts' => $this->present((clone $products)->where('products.is_featured', true)->get(), $categories),
            'newProducts' => $this->present($products->get(), $categories),
        ];
    }

    /** @return array<int, array<string, mixed>> */
    public function categories(): array
    {
        return $this->tree($this->catalog->categories());
    }

    /** @return array<int, array<string, mixed>> */
    public function brands(): array
    {
        return CatalogSection::Brands->ordered()->where('status', 'ACTIVE')->get(['id', 'name', 'slug', 'logo_url'])
            ->map(fn (stdClass $brand) => [
                'id' => $brand->id, 'name' => $brand->name, 'slug' => $brand->slug, 'logoUrl' => $brand->logo_url,
            ])->all();
    }

    /** @return array<int, array<string, mixed>> */
    public function banners(): array
    {
        return CatalogSection::Banners->ordered()->where('status', 'ACTIVE')->whereNotNull('image_url')
            ->get(['id', 'title', 'image_url', 'priority'])
            ->map(fn (stdClass $banner) => [
                'id' => $banner->id, 'title' => $banner->title, 'imageUrl' => $banner->image_url, 'priority' => (int) $banner->priority,
            ])->all();
    }

    /**
     * Danh sách sản phẩm công khai có tìm kiếm, lọc, sắp xếp (SCRUM-75).
     *
     * @param  SearchFilters  $filters  từ SearchProductsRequest::filters()
     * @return array{items: array<int, array<string, mixed>>, pagination: array<string, int>}
     */
    public function productPage(array $filters, int $page, int $perPage): array
    {
        $categories = $this->catalog->categories();
        $query = $this->search->apply($this->products($categories), $filters, $categories);
        $paginator = $this->paginate($query, $page, $perPage);

        return [
            'items' => $this->present(collect($paginator->items()), $categories),
            'pagination' => $this->pagination($paginator),
        ];
    }

    /** @return array{items: array<int, array<string, mixed>>, pagination: array<string, int>} */
    public function shopPage(int $page, int $perPage): array
    {
        $paginator = $this->paginate(Shop::query()->openForSales()->orderBy('shop_name')->orderBy('id'), $page, $perPage);

        return [
            'items' => collect($paginator->items())->map($this->shop(...))->all(),
            'pagination' => $this->pagination($paginator),
        ];
    }

    /** @return array<string, mixed> */
    public function shopDetail(string $slug): array
    {
        $shop = $this->openShop($slug);

        return [
            ...$this->shop($shop),
            'productCount' => $this->products()->where('products.shop_id', $shop->id)->count(),
        ];
    }

    /**
     * Tỉnh/thành có shop mở bán, cho bộ lọc shopProvince của danh sách sản phẩm.
     * province đã cắt khoảng trắng, dùng thẳng làm shopProvince; productCount đếm theo ProductCatalog::listed().
     *
     * @return array<int, array{province: string, shopCount: int, productCount: int}>
     */
    public function shopLocations(): array
    {
        $province = 'trim(address_province)';
        $shops = Shop::query()->openForSales()->toBase()->whereRaw("$province <> ''")
            ->selectRaw("$province as province, count(*) as shop_count")->groupByRaw($province)->orderBy('province')->get();
        $products = $this->catalog->listed()->join('shops', 'shops.id', '=', 'products.shop_id')
            ->groupByRaw('trim(shops.address_province)')
            ->selectRaw('trim(shops.address_province) as province, count(*) as product_count')
            ->pluck('product_count', 'province');

        return $shops->map(fn (stdClass $row) => [
            'province' => $row->province,
            'shopCount' => (int) $row->shop_count,
            'productCount' => (int) $products->get($row->province, 0),
        ])->all();
    }

    /**
     * Sản phẩm công khai khác cùng danh mục với $product, nổi bật trước rồi mới nhất (SCRUM-78).
     *
     * @param  Collection<int, stdClass>  $categories  cây từ ProductCatalog::categories()
     * @return array<int, array<string, mixed>>
     */
    public function relatedTo(string $product, string $category, int $limit, Collection $categories): array
    {
        $items = $this->products($categories)->where('products.category_id', $category)->where('products.id', '<>', $product)
            ->reorder()->orderByDesc('products.is_featured')->orderByDesc('products.created_at')->orderBy('products.id')
            ->limit($limit)->get();

        return $this->present($items, $categories);
    }

    /**
     * Card sản phẩm (cùng định dạng danh sách công khai) cho các id cho trước, theo id.
     * Id không còn công khai (ProductCatalog::listed) bị bỏ qua. Dùng cho wishlist (SCRUM-86).
     *
     * @param  list<string>  $ids
     * @return array<string, array<string, mixed>>
     */
    public function cards(array $ids): array
    {
        if ($ids === []) {
            return [];
        }
        $categories = $this->catalog->categories();
        $cards = $this->present($this->products($categories)->whereIn('products.id', $ids)->get(), $categories);

        return array_column($cards, null, 'id');
    }

    private function openShop(string $slug): Shop
    {
        $shop = Shop::query()->openForSales()->where('slug', $slug)->first();
        abort_if($shop === null, 404, 'Không tìm thấy cửa hàng.');

        return $shop;
    }

    /**
     * Sản phẩm công khai (ProductCatalog::listed), mặc định mới nhất trước.
     *
     * @param  Collection<int, stdClass>|null  $categories
     */
    private function products(?Collection $categories = null): Builder
    {
        return $this->catalog->listed($categories)
            ->select('products.id', 'products.name', 'products.slug', 'products.thumbnail_url', 'products.is_featured',
                'products.rating_average', 'products.rating_count', 'products.category_id', 'products.brand_id', 'products.shop_id')
            ->orderByDesc('products.created_at')->orderBy('products.id');
    }

    /**
     * @param  Collection<int, stdClass>  $products
     * @param  Collection<int, stdClass>  $categories
     * @return array<int, array<string, mixed>>
     */
    private function present(Collection $products, Collection $categories): array
    {
        $ids = $products->pluck('id');
        $prices = DB::table('product_variants')->whereIn('product_id', $ids)
            ->where('status', 'ACTIVE')->where('price', '>', 0)->orderBy('price')->orderBy('id')
            ->get(['product_id', 'price', 'compare_price'])->unique('product_id')->keyBy('product_id');
        $categories = $categories->keyBy('id');
        $brands = DB::table('brands')->whereIn('id', $products->pluck('brand_id')->filter())
            ->get(['id', 'name', 'slug'])->keyBy('id');
        $shops = DB::table('shops')->whereIn('id', $products->pluck('shop_id'))->get(['id', 'shop_name', 'slug'])->keyBy('id');
        // Tồn kho có thể bán: mỗi biến thể tính quantity - reserved_quantity, không âm.
        $stock = DB::table('product_variants as v')->join('inventories as i', 'i.variant_id', '=', 'v.id')
            ->whereIn('v.product_id', $ids)->where('v.status', 'ACTIVE')->groupBy('v.product_id')
            ->selectRaw('v.product_id, sum(case when i.quantity > i.reserved_quantity then i.quantity - i.reserved_quantity else 0 end) as available')
            ->pluck('available', 'product_id');
        $tags = DB::table('product_tags as t')->join('product_tag_mappings as m', 'm.tag_id', '=', 't.id')
            ->whereIn('m.product_id', $ids)->where('t.status', 'ACTIVE')
            ->orderBy('t.sort_order')->orderBy('t.name')->orderBy('t.id')
            ->get(['m.product_id', 't.id', 't.name', 't.slug'])->groupBy('product_id');

        return $products->map(function (stdClass $product) use ($prices, $stock, $categories, $brands, $shops, $tags) {
            $price = $prices->get($product->id);
            $category = $categories->get($product->category_id);
            $brand = $brands->get($product->brand_id);
            $shop = $shops->get($product->shop_id);

            return [
                'id' => $product->id,
                'name' => $product->name,
                'slug' => $product->slug,
                'thumbnailUrl' => $product->thumbnail_url,
                'isFeatured' => (bool) $product->is_featured,
                'ratingAverage' => $this->money($product->rating_average),
                'ratingCount' => (int) $product->rating_count,
                'price' => $this->money($price->price),
                'comparePrice' => $price->compare_price === null ? null : $this->money($price->compare_price),
                'availableStock' => (int) $stock->get($product->id, 0),
                'category' => $category ? ['id' => $category->id, 'name' => $category->name, 'slug' => $category->slug] : null,
                'brand' => $brand ? ['id' => $brand->id, 'name' => $brand->name, 'slug' => $brand->slug] : null,
                'shop' => ['id' => $shop->id, 'name' => $shop->shop_name, 'slug' => $shop->slug],
                'tags' => $tags->get($product->id, collect())
                    ->map(fn (stdClass $tag) => ['id' => $tag->id, 'name' => $tag->name, 'slug' => $tag->slug])->values()->all(),
            ];
        })->values()->all();
    }

    /** @return array<string, mixed> */
    public function shop(Shop $shop): array
    {
        return [
            'id' => $shop->id,
            'name' => $shop->shop_name,
            'slug' => $shop->slug,
            'logoUrl' => $shop->logo_url,
            'bannerUrl' => $shop->banner_url,
            'addressProvince' => $shop->address_province,
            'ratingAverage' => $this->money($shop->rating_average),
            'ratingCount' => $shop->rating_count,
            'followersCount' => $shop->followers_count,
        ];
    }

    /**
     * @param  Collection<int, stdClass>  $categories  danh sách đã sắp theo cây từ ProductCatalog::categories()
     * @return array<int, array<string, mixed>>
     */
    private function tree(Collection $categories): array
    {
        $children = $categories->groupBy(fn (stdClass $item): string => $item->parent_id ?? '');
        $build = function (string $parent) use (&$build, $children): array {
            return $children->get($parent, collect())->map(fn (stdClass $item) => [
                'id' => $item->id, 'name' => $item->name, 'slug' => $item->slug, 'imageUrl' => $item->image_url,
                'children' => $build($item->id),
            ])->values()->all();
        };

        return $build('');
    }

    /**
     * Đếm trước, rồi chỉ tính offset khi trang nằm trong phạm vi. Trang vượt trang cuối trả rỗng
     * (giữ số trang đã yêu cầu trong metadata) mà không chạm tới offset, nên không thể tràn số
     * và không bao giờ trả nhầm dữ liệu của trang khác.
     *
     * @param  Builder|EloquentBuilder<Shop>  $query
     * @return LengthAwarePaginator<int, mixed>
     */
    private function paginate(Builder|EloquentBuilder $query, int $page, int $perPage): LengthAwarePaginator
    {
        $total = ($query instanceof EloquentBuilder ? $query->toBase() : $query)->getCountForPagination();
        $inRange = $total > 0 && $page <= (int) ceil($total / $perPage);

        return new Paginator($inRange ? $query->forPage($page, $perPage)->get() : collect(), $total, $perPage, $page);
    }

    /**
     * @param  LengthAwarePaginator<int, mixed>  $paginator
     * @return array{page: int, perPage: int, total: int, lastPage: int}
     */
    private function pagination(LengthAwarePaginator $paginator): array
    {
        return [
            'page' => $paginator->currentPage(),
            'perPage' => $paginator->perPage(),
            'total' => $paginator->total(),
            'lastPage' => $paginator->lastPage(),
        ];
    }

    private function money(mixed $value): string
    {
        return number_format((float) $value, 2, '.', '');
    }
}
