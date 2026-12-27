<?php

namespace App\Services\RecentlyViewed;

use App\Enums\ProductSort;
use App\Enums\RecentlyViewedSort;
use App\Models\RecentlyViewedProduct;
use App\Models\User;
use App\Services\Catalog\ProductCatalog;
use App\Services\Storefront\ProductSearch;
use App\Services\Storefront\PublicStorefront;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use stdClass;

/**
 * Lịch sử sản phẩm đã xem gần đây của khách (SCRUM-86/87).
 *
 * Mọi truy vấn đều ràng buộc user_id của người đang đăng nhập và tìm dòng theo product_id,
 * nên không có id dòng nào lộ ra ngoài (tránh IDOR). Chỉ sản phẩm còn công khai
 * (ProductCatalog::listed) mới được ghi nhận và mới hiện trong danh sách.
 */
class RecentlyViewedProducts
{
    /** Số mục mặc định và tối đa mỗi lần liệt kê. */
    public const LIMIT = 20;

    public const MAX_LIMIT = 50;

    /** Số mục tối đa giữ lại cho mỗi user; vượt thì xóa các mục xem lâu nhất. */
    public const MAX_ITEMS = 50;

    public function __construct(private ProductCatalog $catalog, private PublicStorefront $storefront, private ProductSearch $search) {}

    /**
     * Ghi nhận user vừa xem sản phẩm. Chống trùng bằng unique (user_id, product_id) + upsert:
     * dòng đã có chỉ được cập nhật viewed_at và view_seq. Upsert và cắt bớt nằm trong cùng transaction,
     * sau khi khóa tài khoản, nên các lần ghi của cùng một user chạy lần lượt và lịch sử không vượt MAX_ITEMS.
     */
    public function record(User $user, string $productId): void
    {
        $productId = strtolower($productId);
        abort_unless($this->catalog->visible($productId), 404, 'Không tìm thấy sản phẩm.');

        DB::transaction(function () use ($user, $productId): void {
            $this->lockOwner($user);
            RecentlyViewedProduct::query()->upsert([[
                'id' => (string) Str::uuid7(),
                'user_id' => $user->id,
                'product_id' => $productId,
                // Ghi tới mili giây: query builder tự định dạng Carbon về giây sẽ làm lẫn thứ tự.
                'viewed_at' => now()->format('Y-m-d H:i:s.v'),
                'view_seq' => 0,
            ]], ['user_id', 'product_id'], ['viewed_at']);

            // Số thứ tự lượt xem tăng dần theo user, phân định các lượt xem trùng mili giây (id không đổi
            // khi xem lại nên không dùng được). Đọc max sau khi đã khóa/ghi nên không có hai lượt cùng số.
            $sequence = (int) $this->ownRows($user)->max('view_seq') + 1;
            $this->ownRows($user)->where('product_id', $productId)->update(['view_seq' => $sequence]);

            // MySQL không cho LIMIT trong subquery IN, nên lấy id thừa trước rồi mới xóa.
            // Mỗi lần ghi chỉ thêm tối đa một dòng, nên số dòng thừa luôn rất nhỏ.
            $stale = $this->latestFirst($this->ownRows($user))
                ->offset(self::MAX_ITEMS)->limit(1000)->pluck('id');
            if ($stale->isNotEmpty()) {
                $this->ownRows($user)->whereIn('id', $stale)->delete();
            }
        }, 3);
    }

    /**
     * Sản phẩm đã xem còn công khai, mặc định xem gần nhất trước. Mỗi mục là card sản phẩm của storefront
     * kèm priceMax (giá cao nhất khi các biến thể khác giá, ngược lại null), viewedAt, variantsCount
     * (số biến thể đang bán) và defaultVariantId (id biến thể khi chỉ có đúng một, để thêm thẳng vào giỏ).
     *
     * @param  list<string>  $terms  từ khóa phải có đủ trong tên sản phẩm (cùng cách tìm với storefront)
     * @return list<array<string, mixed>>
     */
    public function list(User $user, int $limit, array $terms = [], RecentlyViewedSort $sort = RecentlyViewedSort::ViewedDesc): array
    {
        $categories = $this->catalog->categories();
        $query = $this->search->filter($this->listedRows($user, $categories), [
            'q' => $terms, 'category' => [], 'brand' => [], 'shop' => null, 'shopProvince' => [],
            'priceMin' => null, 'priceMax' => null, 'ratingMin' => null,
            'inStock' => null, 'featured' => null, 'sort' => ProductSort::Relevance,
        ], $categories);
        $rows = $this->sort($query, $sort)->limit($limit)->get(['rv.product_id', 'rv.viewed_at']);

        $ids = array_values($rows->pluck('product_id')->map(fn ($id) => (string) $id)->all());
        $cards = $this->storefront->cards($ids);
        $variants = $this->variantSummaries($ids);
        $items = [];
        foreach ($rows as $row) {
            $card = $cards[$row->product_id] ?? null;
            $summary = $variants[$row->product_id] ?? null;
            if ($card === null || $summary === null) {
                continue; // Vừa bị ẩn giữa hai truy vấn.
            }
            $max = (float) $summary->price_max;
            $count = (int) $summary->variants_count;
            $items[] = [
                ...$card,
                'priceMax' => $max > (float) $card['price'] ? number_format($max, 2, '.', '') : null,
                'viewedAt' => $row->viewed_at === null ? null : Carbon::parse($row->viewed_at)->toIso8601String(),
                'variantsCount' => $count,
                'defaultVariantId' => $count === 1 ? (string) $summary->variant_id : null,
            ];
        }

        return $items;
    }

    /** Số sản phẩm trong lịch sử còn công khai (không áp tìm kiếm): số trên tiêu đề trang "Sản phẩm đã xem". */
    public function count(User $user): int
    {
        return $this->listedRows($user)->count();
    }

    /** Xóa một sản phẩm khỏi lịch sử, idempotent. */
    public function remove(User $user, string $productId): void
    {
        $this->ownRows($user)->where('product_id', strtolower($productId))->delete();
    }

    /** Xóa toàn bộ lịch sử xem của user, idempotent. */
    public function clear(User $user): void
    {
        $this->ownRows($user)->delete();
    }

    /**
     * Khóa dòng user để các lần ghi lịch sử của cùng tài khoản chạy lần lượt: nếu không, hai request
     * ghi hai sản phẩm khác nhau khi đã đủ MAX_ITEMS có thể cùng chọn một mục cũ để xóa và còn dư một mục.
     *
     * SQLite bỏ qua lockForUpdate và vốn chỉ cho một transaction ghi tại một thời điểm: câu upsert ngay
     * sau đây đã lấy khóa ghi cho cả database. Đọc trước ở transaction DEFERRED còn khiến hai request
     * cùng giữ khóa đọc rồi tranh nhau nâng lên khóa ghi ("database is locked"), nên bỏ qua với SQLite.
     */
    private function lockOwner(User $user): void
    {
        if (DB::connection()->getDriverName() === 'sqlite') {
            return;
        }
        User::query()->whereKey($user->getKey())->lockForUpdate()->first();
    }

    /**
     * Xem gần nhất trước; lượt xem trùng viewed_at phân định bằng view_seq (lượt xem sau có số lớn hơn).
     *
     * @param  Builder<RecentlyViewedProduct>  $query
     * @return Builder<RecentlyViewedProduct>
     */
    private function latestFirst(Builder $query): Builder
    {
        return $query->orderByDesc('viewed_at')->orderByDesc('view_seq');
    }

    /** @return Builder<RecentlyViewedProduct> */
    private function ownRows(User $user): Builder
    {
        return RecentlyViewedProduct::query()->where('user_id', $user->id);
    }

    /**
     * Dòng lịch sử của user mà sản phẩm còn công khai, nối với products để tìm theo tên và sắp theo giá.
     *
     * @param  Collection<int, stdClass>|null  $categories
     */
    private function listedRows(User $user, ?Collection $categories = null): QueryBuilder
    {
        return $this->catalog->listed($categories)
            ->join('recentlyviewedproduct as rv', 'rv.product_id', '=', 'products.id')
            ->where('rv.user_id', $user->id);
    }

    /**
     * Theo thời điểm xem, lượt xem trùng viewed_at phân định bằng view_seq như latestFirst().
     * Sắp theo giá (giá công khai thấp nhất của sản phẩm) thì các mục cùng giá xếp xem gần nhất trước.
     */
    private function sort(QueryBuilder $query, RecentlyViewedSort $sort): QueryBuilder
    {
        match ($sort) {
            RecentlyViewedSort::ViewedDesc => $query,
            RecentlyViewedSort::ViewedAsc => $query->orderBy('rv.viewed_at')->orderBy('rv.view_seq'),
            RecentlyViewedSort::PriceAsc => $query->orderBy($this->search->minPrice()),
            RecentlyViewedSort::PriceDesc => $query->orderByDesc($this->search->minPrice()),
        };
        if ($sort !== RecentlyViewedSort::ViewedAsc) {
            $query->orderByDesc('rv.viewed_at')->orderByDesc('rv.view_seq');
        }

        return $query;
    }

    /**
     * Biến thể đang bán (ACTIVE, giá > 0) theo product_id: số lượng, giá cao nhất và một id
     * (là id duy nhất khi sản phẩm chỉ có một biến thể đang bán).
     *
     * @param  list<string>  $ids
     * @return array<string, stdClass>
     */
    private function variantSummaries(array $ids): array
    {
        if ($ids === []) {
            return [];
        }

        return DB::table('product_variants')->whereIn('product_id', $ids)
            ->where('status', 'ACTIVE')->where('price', '>', 0)->groupBy('product_id')
            ->selectRaw('product_id, count(*) as variants_count, max(price) as price_max, min(id) as variant_id')
            ->get()->keyBy('product_id')->all();
    }
}
