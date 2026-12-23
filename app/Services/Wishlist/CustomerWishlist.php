<?php

namespace App\Services\Wishlist;

use App\Models\User;
use App\Services\Catalog\ProductCatalog;
use App\Services\Storefront\PublicStorefront;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Danh sách yêu thích của khách (SCRUM-86/87).
 *
 * Mọi truy vấn đều đi qua wishlist của người đang đăng nhập và tìm dòng theo product_id,
 * nên không có id dòng trung gian nào lộ ra ngoài (tránh IDOR). Chỉ sản phẩm còn công khai
 * (ProductCatalog::listed) mới thêm được và mới hiện trong danh sách/trạng thái; dòng của
 * sản phẩm bị ẩn vẫn giữ lại để hiện lại khi sản phẩm mở bán trở lại.
 *
 * @phpstan-type WishlistPage array{items: list<array<string, mixed>>, pagination: array{page: int, perPage: int, total: int, lastPage: int}}
 */
class CustomerWishlist
{
    public const PER_PAGE = 12;

    public const MAX_PER_PAGE = 50;

    /** Số sản phẩm tối đa mỗi lần hỏi trạng thái. */
    public const MAX_STATUS_IDS = 50;

    public function __construct(private ProductCatalog $catalog, private PublicStorefront $storefront) {}

    /**
     * Sản phẩm yêu thích còn công khai, mới thêm trước. Mỗi mục là card sản phẩm của storefront
     * kèm priceMax (giá cao nhất khi các biến thể khác giá, ngược lại null) và addedAt.
     *
     * @return WishlistPage
     */
    public function page(User $user, int $page, int $perPage): array
    {
        $query = $this->items($user)
            ->whereIn('wi.product_id', $this->catalog->listed()->select('products.id'));
        $total = (clone $query)->count();
        $lastPage = max(1, (int) ceil($total / $perPage));
        // Id dạng UUIDv7 tăng theo thời gian, nên sắp theo id phân định được các dòng thêm cùng một giây.
        $rows = $page > $lastPage ? collect() : $query->orderByDesc('wi.created_at')->orderByDesc('wi.id')
            ->forPage($page, $perPage)->get(['wi.product_id', 'wi.created_at']);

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
                'addedAt' => $row->created_at === null ? null : Carbon::parse($row->created_at)->toIso8601String(),
            ];
        }

        return [
            'items' => $items,
            'pagination' => ['page' => $page, 'perPage' => $perPage, 'total' => $total, 'lastPage' => $lastPage],
        ];
    }

    /**
     * Thêm sản phẩm vào wishlist, idempotent. Trả true nếu vừa thêm mới, false nếu đã có từ trước.
     * Chống trùng bằng unique (wishlist_id, product_id) + insertOrIgnore, không kiểm tra trước rồi mới thêm.
     */
    public function add(User $user, string $productId): bool
    {
        $productId = strtolower($productId);
        abort_unless($this->catalog->visible($productId), 404, 'Không tìm thấy sản phẩm.');

        return DB::transaction(function () use ($user, $productId): bool {
            // Câu lệnh đầu tiên phải là ghi. Transaction SQLite DEFERRED chỉ lấy khóa ghi ở câu ghi đầu tiên:
            // nếu đọc trước (như firstOrCreate), hai request đồng thời cùng giữ khóa đọc rồi tranh nhau nâng
            // lên khóa ghi, và SQLite trả "database is locked" ngay thay vì chờ busy_timeout. Ghi trước thì
            // request sau chỉ chờ request trước commit. unique(user_id) + insertOrIgnore vẫn giữ một wishlist/user.
            $now = now();
            DB::table('wishlists')->insertOrIgnore([
                'id' => (string) Str::uuid7(), 'user_id' => $user->id, 'created_at' => $now, 'updated_at' => $now,
            ]);
            $wishlistId = (string) DB::table('wishlists')->where('user_id', $user->id)->value('id');
            $inserted = DB::table('wishlistitems')->insertOrIgnore([
                'id' => (string) Str::uuid7(),
                'wishlist_id' => $wishlistId,
                'product_id' => $productId,
                'created_at' => $now,
            ]);
            if ($inserted > 0) {
                DB::table('wishlists')->where('id', $wishlistId)->update(['updated_at' => $now]);
            }

            return $inserted > 0;
        }, 3); // Phòng hờ: Laravel chạy lại cả transaction khi gặp lỗi khóa/deadlock (ví dụ hết busy_timeout).
    }

    /** Bỏ sản phẩm khỏi wishlist, idempotent: không có dòng nào cũng coi là thành công. */
    public function remove(User $user, string $productId): void
    {
        $productId = strtolower($productId);
        DB::table('wishlistitems')
            ->whereIn('wishlist_id', DB::table('wishlists')->where('user_id', $user->id)->select('id'))
            ->where('product_id', $productId)
            ->delete();
    }

    /**
     * Trạng thái yêu thích của nhiều sản phẩm, khớp với những gì danh sách hiển thị:
     * true khi sản phẩm nằm trong wishlist và còn công khai. Khóa là id dạng chữ thường.
     *
     * @param  list<string>  $productIds
     * @return array<string, bool>
     */
    public function statuses(User $user, array $productIds): array
    {
        $productIds = array_values(array_unique(array_map(strtolower(...), $productIds)));
        $saved = $this->items($user)->whereIn('wi.product_id', $productIds)
            ->whereIn('wi.product_id', $this->catalog->listed()->select('products.id'))
            ->pluck('wi.product_id')->flip();

        $statuses = [];
        foreach ($productIds as $id) {
            $statuses[$id] = $saved->has($id);
        }

        return $statuses;
    }

    /** Các dòng wishlistitems thuộc wishlist của user. */
    private function items(User $user): Builder
    {
        return DB::table('wishlistitems as wi')
            ->join('wishlists as w', 'w.id', '=', 'wi.wishlist_id')
            ->where('w.user_id', $user->id);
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
