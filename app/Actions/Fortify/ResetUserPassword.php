<?php

namespace App\Actions\Fortify;

use App\Concerns\PasswordValidationRules;
use App\Models\User;
use Illuminate\Support\Facades\Validator;
use Laravel\Fortify\Contracts\ResetsUserPasswords;

class ResetUserPassword implements ResetsUserPasswords
{
    use PasswordValidationRules;

    /**
     * Validate and reset the user's forgotten password.
     *
     * Sau khi đổi mật khẩu, mọi phiên cũ của tài khoản bị hủy bằng cách xóa các bản ghi
     * trong bảng sessions. Không dùng Auth::logoutOtherDevices() vì hàm này cần người dùng
     * đang đăng nhập và middleware AuthenticateSession, còn luồng đặt lại mật khẩu chạy
     * khi chưa đăng nhập. Sau action này Fortify (CompletePasswordReset) còn đổi
     * remember_token, nên cookie "ghi nhớ đăng nhập" cũ cũng mất hiệu lực.
     *
     * @param  array<string, string>  $input
     */
    public function reset(User $user, array $input): void
    {
        Validator::make($input, [
            'password' => $this->passwordRules(),
        ])->validate();

        $user->forceFill([
            'password' => $input['password'],
        ])->save();

        $user->terminateSessions();
    }
}
