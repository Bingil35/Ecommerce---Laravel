<?php

namespace App\Services\Storefront;

use App\Enums\ProductSort;
use App\Models\Shop;
use App\Services\Catalog\ProductCatalog;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use stdClass;

/**
 * Tìm kiếm, lọc và sắp xếp sản phẩm công khai (SCRUM-75), áp lên truy vấn đã qua ProductCatalog::listed().
 *
 * Mọi giá trị người dùng nhập đi qua binding; sort chỉ ánh xạ từ whitelist của SearchProductsRequest.
 *
 * @phpstan-type SearchFilters array{q: list<string>, category: list<string>, brand: list<string>, shop: ?string, shopProvince: list<string>, priceMin: ?string,
 *     priceMax: ?string, ratingMin: ?string, inStock: ?bool, featured: ?bool, sort: ProductSort}
 */
class ProductSearch
{
    /** Ký tự thoát của LIKE: chạy giống nhau trên MySQL và SQLite (dấu \ cần viết khác nhau ở hai hệ). */
    private const LIKE_ESCAPE = '!';

    public function __construct(private ProductCatalog $catalog) {}

    /**
     * @param  SearchFilters  $filters
     * @param  Collection<int, stdClass>  $categories  cây danh mục đang bật từ ProductCatalog::categories()
     */
    public function apply(Builder $query, array $filters, Collection $categories): Builder
    {
        return $this->sort($this->filter($query, $filters, $categories), $filters['sort']);
    }

    /**
     * Chỉ áp bộ lọc (không sắp xếp), để nơi khác như wishlist (SCRUM-88) dùng chung định nghĩa
     * từ khóa, giá và còn hàng với danh sách công khai rồi tự sắp xếp theo cách của mình.
     *
     * @param  SearchFilters  $filters
     * @param  Collection<int, stdClass>  $categories  cây danh mục đang bật từ ProductCatalog::categories()
     */
    public function filter(Builder $query, array $filters, Collection $categories): Builder
    {
        // Mỗi từ khóa phải có trong tên (AND), so khớp theo collation của cơ sở dữ liệu.
        foreach ($filters['q'] as $term) {
            $query->whereRaw("products.name like ? escape '".self::LIKE_ESCAPE."'", ['%'.$this->escapeLike($term).'%']);
        }

        // Trong một nhóm (nhiều danh mục, thương hiệu, tỉnh/thành) là OR; giữa các nhóm là AND.
        if (($values = $filters['category']) !== []) {
            $selected = $categories->filter(fn (stdClass $item) => in_array($item->slug, $values, true) || in_array($item->id, $values, true))
                ->pluck('id')->all();
            abort_if($selected === [], 404, 'Không tìm thấy danh mục.');
            // Gồm mọi danh mục con: path của con chứa id của tổ tiên.
            $query->whereIn('products.category_id', $categories
                ->filter(fn (stdClass $item) => array_intersect($selected, $item->path) !== [])->pluck('id'));
        }
        if (($values = $filters['brand']) !== []) {
            $brands = DB::table('brands')->where('status', 'ACTIVE')
                ->where(fn (Builder $q) => $q->whereIn('slug', $values)->orWhereIn('id', $values))->pluck('id');
            abort_if($brands->isEmpty(), 404, 'Không tìm thấy thương hiệu.');
            $query->whereIn('products.brand_id', $brands);
        }
        if (($value = $filters['shop']) !== null) {
            $shop = Shop::query()->openForSales()->where(fn ($q) => $q->where('slug', $value)->orWhere('id', $value))->value('id');
            abort_if($shop === null, 404, 'Không tìm thấy cửa hàng.');
            $query->where('products.shop_id', $shop);
        }
        if (($values = $filters['shopProvince']) !== []) {
            // So với giá trị đã cắt khoảng trắng, giống cách shop-locations gom nhóm; hoa thường theo collation.
            $query->whereIn('products.shop_id', DB::table('shops')->whereIn(DB::raw('trim(address_province)'), $values)->select('id'));
        }

        if ($filters['priceMin'] !== null) {
            $this->wherePrice($query, '>=', $filters['priceMin']);
        }
        if ($filters['priceMax'] !== null) {
            $this->wherePrice($query, '<=', $filters['priceMax']);
        }
        if ($filters['ratingMin'] !== null) {
            $query->where('products.rating_average', '>=', $filters['ratingMin']);
        }
        if ($filters['inStock'] !== null) {
            // Cùng định nghĩa với availableStock: có biến thể ACTIVE mà tồn thực > số đang giữ.
            $query->whereExists(fn (Builder $q) => $q->from('product_variants as sv')
                ->join('inventories as si', 'si.variant_id', '=', 'sv.id')
                ->whereColumn('sv.product_id', 'products.id')->where('sv.status', 'ACTIVE')
                ->whereColumn('si.quantity', '>', 'si.reserved_quantity'), not: ! $filters['inStock']);
        }
        if ($filters['featured'] !== null) {
            $query->where('products.is_featured', $filters['featured']);
        }

        return $query;
    }

    /** Mọi kiểu sắp xếp kết thúc bằng products.id để thứ tự xác định tuyệt đối giữa các trang. */
    private function sort(Builder $query, ProductSort $sort): Builder
    {
        $query->reorder();
        match ($sort) {
            // Liên quan nhất: chưa chấm điểm khớp từ khóa (Optional), tạm xếp giá tăng dần dù có q hay không.
            ProductSort::Relevance, ProductSort::PriceAsc => $query->orderBy($this->minPrice()),
            ProductSort::PriceDesc => $query->orderByDesc($this->minPrice()),
            ProductSort::NameAsc => $query->orderBy('products.name'),
            ProductSort::NameDesc => $query->orderByDesc('products.name'),
            ProductSort::RatingDesc => $query->orderByDesc('products.rating_average')->orderByDesc('products.rating_count'),
            ProductSort::BestSelling => $query->orderByDesc($this->soldQuantity()),
            ProductSort::Newest => $query->orderByDesc('products.created_at'),
        };

        return $query->orderBy('products.id');
    }

    /**
     * So giá công khai với số người dùng nhập. Ép kiểu trong SQL vì PDO bind số thực thành chuỗi,
     * mà SQLite luôn coi số nhỏ hơn chuỗi khi so với kết quả subquery.
     *
     * @param  '>='|'<='  $operator
     */
    private function wherePrice(Builder $query, string $operator, string $value): void
    {
        // Binding của subquery đã thêm trước, nên giá trị gắn cuối khớp với dấu ? của cast.
        $query->where(fn (Builder $sub) => $this->minPrice($sub), $operator, DB::raw('cast(? as decimal(18,2))'))
            ->addBinding($value, 'where');
    }

    /** Giá công khai của sản phẩm: giá thấp nhất trong các biến thể đang bán (khớp price của PublicStorefront). */
    public function minPrice(?Builder $query = null): Builder
    {
        $query = ($query ?? DB::query())->from('product_variants as pv');

        return $this->catalog->sellableVariants($query, 'pv')->selectRaw('min(pv.price)');
    }

    /** Tổng đã bán của mọi biến thể, kể cả biến thể đã ngừng bán: lượt bán là lịch sử của sản phẩm. */
    private function soldQuantity(): Builder
    {
        return DB::table('product_variants as bv')->join('inventories as bi', 'bi.variant_id', '=', 'bv.id')
            ->whereColumn('bv.product_id', 'products.id')->selectRaw('coalesce(sum(bi.sold_quantity), 0)');
    }

    private function escapeLike(string $term): string
    {
        $escape = self::LIKE_ESCAPE;

        return str_replace([$escape, '%', '_'], [$escape.$escape, $escape.'%', $escape.'_'], $term);
    }
}
