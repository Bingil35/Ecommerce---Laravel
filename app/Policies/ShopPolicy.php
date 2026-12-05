<?php

namespace App\Policies;

use App\Models\Shop;
use App\Models\User;
use Illuminate\Auth\Access\Response;

/**
 * Chủ cửa hàng (có vai trò SHOP_OWNER) chỉ thao tác được cửa hàng của mình.
 * Admin đi qua mọi kiểm tra nhờ Gate::before trong AppServiceProvider; tài khoản bị khóa thì bị chặn ở đó.
 */
class ShopPolicy
{
    private const DENIED_MESSAGE = 'Bạn không có quyền truy cập cửa hàng này.';

    public function view(User $user, Shop $shop): Response
    {
        return $this->ownerOnly($user, $shop);
    }

    public function update(User $user, Shop $shop): Response
    {
        return $this->ownerOnly($user, $shop);
    }

    public function delete(User $user, Shop $shop): Response
    {
        return $this->ownerOnly($user, $shop);
    }

    private function ownerOnly(User $user, Shop $shop): Response
    {
        return $shop->owner_user_id === $user->id && $user->hasRole('SHOP_OWNER')
            ? Response::allow()
            : Response::deny(self::DENIED_MESSAGE);
    }
}
