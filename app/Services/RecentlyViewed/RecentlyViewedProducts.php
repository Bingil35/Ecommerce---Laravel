<?php

namespace App\Services\RecentlyViewed;

use App\Models\RecentlyViewedProduct;
use App\Models\User;
use App\Services\Catalog\ProductCatalog;
use App\Services\Storefront\PublicStorefront;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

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

    public function __construct(private ProductCatalog $catalog, private PublicStorefront $storefront) {}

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
     * Sản phẩm đã xem còn công khai, xem gần nhất trước. Mỗi mục là card sản phẩm của storefront
     * kèm priceMax (giá cao nhất khi các biến thể khác giá, ngược lại null) và viewedAt.
     *
     * @return list<array<string, mixed>>
     */
    public function list(User $user, int $limit): array
    {
        $rows = $this->latestFirst($this->ownRows($user)
            ->whereIn('product_id', $this->catalog->listed()->select('products.id')))
            ->limit($limit)->get(['product_id', 'viewed_at']);

        $ids = array_values($rows->pluck('product_id')->map(fn ($id) => (string) $id)->all());
        $cards = $this->storefront->cards($ids);
        $maxPrices = $this->maxPrices($ids);
        $items = [];
        foreach ($rows as $row) {
            $card = $cards[$row->product_id] ?? null;
            if ($card === null) {
                continue; // Vừa bị ẩn giữa hai truy vấn.
            }
            $max = $maxPrices[$row->product_id] ?? null;
            $items[] = [
                ...$card,
                'priceMax' => $max !== null && (float) $max > (float) $card['price'] ? number_format((float) $max, 2, '.', '') : null,
                'viewedAt' => $row->viewed_at?->toIso8601String(),
            ];
        }

        return $items;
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
     * Giá cao nhất của các biến thể đang bán (ACTIVE, giá > 0), theo product_id.
     *
     * @param  list<string>  $ids
     * @return array<string, string>
     */
    private function maxPrices(array $ids): array
    {
        if ($ids === []) {
            return [];
        }

        return DB::table('product_variants')->whereIn('product_id', $ids)
            ->where('status', 'ACTIVE')->where('price', '>', 0)
            ->groupBy('product_id')->selectRaw('product_id, max(price) as price_max')
            ->pluck('price_max', 'product_id')->all();
    }
}
