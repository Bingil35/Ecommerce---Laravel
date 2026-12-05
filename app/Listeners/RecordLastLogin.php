<?php

namespace App\Listeners;

use App\Models\User;
use Illuminate\Auth\Events\Login;

/**
 * Ghi lại thời điểm đăng nhập thành công gần nhất (users.last_login_at).
 *
 * Sự kiện Login chỉ được phát khi phiên thực sự được tạo: đăng nhập bằng mật khẩu
 * (tài khoản ACTIVE), tự đăng nhập sau đăng ký, hoặc đăng nhập lại bằng cookie "ghi nhớ".
 * Không đụng tới updated_at để cột này vẫn phản ánh lần sửa dữ liệu tài khoản.
 */
class RecordLastLogin
{
    public function handle(Login $event): void
    {
        if (! $event->user instanceof User) {
            return;
        }

        $user = $event->user;

        User::withoutTimestamps(fn () => $user->forceFill(['last_login_at' => now()])->saveQuietly());
    }
}
