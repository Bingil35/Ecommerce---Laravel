<?php

namespace App\Services\ShopFollow;

use App\Models\Shop;
use App\Models\User;
use App\Services\Storefront\PublicStorefront;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Theo dõi cửa hàng của khách (SCRUM-86/87).
 *
 * shops.followers_count là cột đếm phi chuẩn hóa: chỉ tăng khi insertOrIgnore thật sự thêm dòng và
 * chỉ giảm khi delete thật sự xóa dòng, trong cùng transaction, nên luôn khớp số dòng shopfollowers
 * kể cả khi nhiều request chạy đồng thời. Mọi truy vấn ràng buộc user_id của người đang đăng nhập và
 * tìm theo shop_id, nên không có id dòng nào lộ ra ngoài (tránh IDOR). Chỉ shop đang mở bán
 * (Shop::openForSales: ACTIVE và chủ shop còn hoạt động) mới theo dõi được và mới hiện trong danh sách.
 *
 * @phpstan-type FollowedShopPage array{items: list<array<string, mixed>>, pagination: array{page: int, perPage: int, total: int, lastPage: int}}
 */
class ShopFollows
{
    public const PER_PAGE = 12;

    public const MAX_PER_PAGE = 50;

    public function __construct(private PublicStorefront $storefront) {}

    /**
     * Theo dõi shop, idempotent. Trả true nếu vừa theo dõi, false nếu đã theo dõi từ trước.
     * Chống trùng bằng unique (shop_id, user_id) + insertOrIgnore, không kiểm tra trước rồi mới thêm.
     */
    public function follow(User $user, string $shopId): bool
    {
        $shop = $this->openShop($shopId);
        if ((int) $shop->owner_user_id === (int) $user->id) {
            throw ValidationException::withMessages(['shopId' => 'Bạn không thể theo dõi cửa hàng của chính mình.']);
        }

        return DB::transaction(function () use ($user, $shop): bool {
            $inserted = DB::table('shopfollowers')->insertOrIgnore([
                'id' => (string) Str::uuid7(),
                'shop_id' => $shop->id,
                'user_id' => $user->id,
                'created_at' => now(),
            ]);
            if ($inserted > 0) {
                // Query builder thay vì Eloquent để không đổi shops.updated_at (thời điểm sửa thông tin shop).
                DB::table('shops')->where('id', $shop->id)->increment('followers_count');
            }

            return $inserted > 0;
        });
    }

    /**
     * Bỏ theo dõi, idempotent. Không đòi shop còn mở bán, để khách luôn bỏ theo dõi được.
     * followers_count chỉ giảm khi thật sự xóa được dòng và không bao giờ âm.
     */
    public function unfollow(User $user, string $shopId): void
    {
        $shopId = strtolower($shopId);

        DB::transaction(function () use ($user, $shopId): void {
            $deleted = DB::table('shopfollowers')->where('shop_id', $shopId)->where('user_id', $user->id)->delete();
            if ($deleted > 0) {
                DB::table('shops')->where('id', $shopId)->where('followers_count', '>', 0)->decrement('followers_count');
            }
        });
    }

    /** User có đang theo dõi shop (đang mở bán) hay không. */
    public function isFollowing(User $user, string $shopId): bool
    {
        $shop = $this->openShop($shopId);

        return DB::table('shopfollowers')->where('shop_id', $shop->id)->where('user_id', $user->id)->exists();
    }

    /**
     * Shop đang theo dõi còn mở bán, mới theo dõi trước. Mỗi mục là thông tin shop công khai
     * (như danh sách shop của storefront) kèm followedAt.
     *
     * @return FollowedShopPage
     */
    public function page(User $user, int $page, int $perPage): array
    {
        $query = Shop::query()->openForSales()
            ->join('shopfollowers as sf', 'sf.shop_id', '=', 'shops.id')
            ->where('sf.user_id', $user->id);
        $total = (clone $query)->count();
        $lastPage = max(1, (int) ceil($total / $perPage));
        // Id dạng UUIDv7 tăng theo thời gian, nên sắp theo id phân định được các lượt theo dõi cùng một giây.
        $shops = $page > $lastPage ? collect() : $query->select('shops.*', 'sf.created_at as followed_at')
            ->orderByDesc('sf.created_at')->orderByDesc('sf.id')
            ->forPage($page, $perPage)->get();

        return [
            'items' => array_values($shops->map(fn (Shop $shop) => [
                ...$this->storefront->shop($shop),
                'followedAt' => $shop->getAttribute('followed_at') === null
                    ? null : Carbon::parse($shop->getAttribute('followed_at'))->toIso8601String(),
            ])->all()),
            'pagination' => ['page' => $page, 'perPage' => $perPage, 'total' => $total, 'lastPage' => $lastPage],
        ];
    }

    /**
     * Gỡ mọi lượt theo dõi của tài khoản sắp bị xóa, giảm followers_count tương ứng.
     * Gọi từ sự kiện User::deleting (cùng transaction với việc xóa tài khoản), vì khóa ngoại
     * cascadeOnDelete tự xóa dòng shopfollowers nhưng không cập nhật được cột đếm.
     */
    public function releaseUser(User $user): void
    {
        $followed = DB::table('shopfollowers')->where('user_id', $user->id)->select('shop_id');
        DB::table('shops')->whereIn('id', $followed)->where('followers_count', '>', 0)->decrement('followers_count');
        DB::table('shopfollowers')->where('user_id', $user->id)->delete();
    }

    private function openShop(string $shopId): Shop
    {
        $shop = Shop::query()->openForSales()->whereKey(strtolower($shopId))->first();
        abort_if($shop === null, 404, 'Không tìm thấy cửa hàng.');

        return $shop;
    }
}
