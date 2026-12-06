<?php

namespace App\Support;

use App\Models\User;

/**
 * Xác định trang đích sau khi đăng nhập / đăng ký / xác minh email theo vai trò.
 * Thứ tự ưu tiên: ADMIN > SHOP_OWNER > CUSTOMER (mặc định).
 *
 * Đây chỉ là điều hướng; quyền truy cập thực sự vẫn do middleware `role:` kiểm tra ở backend.
 */
class RoleHome
{
    public static function for(?User $user): string
    {
        $roles = $user?->roles()->pluck('name')->all() ?? [];

        return match (true) {
            in_array('ADMIN', $roles, true) => route('admin.dashboard', absolute: false),
            in_array('SHOP_OWNER', $roles, true) => route('shop-owner.dashboard', absolute: false),
            default => route('dashboard', absolute: false),
        };
    }
}
