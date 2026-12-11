<?php

namespace App\Http\Controllers\Shop;

use App\Http\Controllers\Controller;
use App\Http\Resources\ShopResource;
use App\Models\Shop;
use App\Models\User;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Các trang React của cửa hàng (SCRUM-108). Trang chỉ nhận dữ liệu ban đầu ở đây;
 * gửi đăng ký, lưu hồ sơ và tải ảnh đi qua API trong routes/shop.php.
 */
class ShopPageController extends Controller
{
    /**
     * Đăng ký bán hàng, hoặc kết quả xét duyệt nếu tài khoản đã gửi đăng ký.
     */
    public function registration(Request $request, #[CurrentUser] User $user): Response|RedirectResponse
    {
        $shop = $user->shop()->first();

        // Đã được cấp quyền chủ shop thì quản lý ở trang hồ sơ cửa hàng.
        if ($shop !== null && $user->hasRole('SHOP_OWNER')) {
            return to_route('shop-owner.shop.edit');
        }

        return Inertia::render('shop/register', [
            'shop' => $this->shopData($request, $shop),
        ]);
    }

    /**
     * Hồ sơ cửa hàng của chủ shop đang đăng nhập (shop = null khi tài khoản chưa có cửa hàng).
     */
    public function edit(Request $request, #[CurrentUser] User $user): Response
    {
        $shop = $user->shop()->first();

        if ($shop !== null) {
            Gate::authorize('view', $shop);
        }

        return Inertia::render('shop/profile', [
            'shop' => $this->shopData($request, $shop),
        ]);
    }

    /**
     * @return array<string, mixed>|null
     */
    private function shopData(Request $request, ?Shop $shop): ?array
    {
        return $shop === null ? null : ShopResource::make($shop)->resolve($request);
    }
}
