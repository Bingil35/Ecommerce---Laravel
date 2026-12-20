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
     * dòng đã có chỉ được cập nhật viewed_at. Upsert và cắt bớt nằm trong cùng transaction.
     */
    public function record(User $user, string $productId): void
    {
        $productId = strtolower($productId);
        abort_unless($this->catalog->visible($productId), 404, 'Không tìm thấy sản phẩm.');

        DB::transaction(function () use ($user, $productId): void {
            RecentlyViewedProduct::query()->upsert([[
                'id' => (string) Str::uuid7(),
                'user_id' => $user->id,
                'product_id' => $productId,
                // Ghi tới mili giây: query builder tự định dạng Carbon về giây sẽ làm lẫn thứ tự.
                'viewed_at' => now()->format('Y-m-d H:i:s.v'),
            ]], ['user_id', 'product_id'], ['viewed_at']);

            // MySQL không cho LIMIT trong subquery IN, nên lấy id thừa trước rồi mới xóa.
            // Mỗi lần ghi chỉ thêm tối đa một dòng, nên số dòng thừa luôn rất nhỏ.
            $stale = $this->ownRows($user)->orderByDesc('viewed_at')->orderByDesc('id')
                ->offset(self::MAX_ITEMS)->limit(1000)->pluck('id');
            if ($stale->isNotEmpty()) {
                $this->ownRows($user)->whereIn('id', $stale)->delete();
            }
        });
    }

    /**
     * Sản phẩm đã xem còn công khai, xem gần nhất trước. Mỗi mục là card sản phẩm của storefront
     * kèm priceMax (giá cao nhất khi các biến thể khác giá, ngược lại null) và viewedAt.
     *
     * @return list<array<string, mixed>>
     */
    public function list(User $user, int $limit): array
    {
        $rows = $this->ownRows($user)
            ->whereIn('product_id', $this->catalog->listed()->select('products.id'))
            ->orderByDesc('viewed_at')->orderByDesc('id')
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
