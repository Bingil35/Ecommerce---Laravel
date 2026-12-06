<?php

namespace App\Actions\Fortify;

use App\Concerns\PasswordValidationRules;
use App\Concerns\ProfileValidationRules;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Laravel\Fortify\Contracts\CreatesNewUsers;

class CreateNewUser implements CreatesNewUsers
{
    use PasswordValidationRules, ProfileValidationRules;

    /**
     * Validate and create a newly registered user.
     *
     * Chỉ đọc name, email, password từ input; `terms` chỉ để kiểm tra người dùng đã
     * đồng ý điều khoản sử dụng (lưu thời điểm vào terms_accepted_at, không lưu giá trị).
     * Mọi trường khác do client gửi (role, roles, status, email_verified_at...) đều bị
     * bỏ qua: tài khoản mới luôn ACTIVE, chưa xác minh email và chỉ có vai trò CUSTOMER.
     *
     * @param  array<string, mixed>  $input
     */
    public function create(array $input): User
    {
        $validated = Validator::make($input, [
            ...$this->profileRules(),
            'password' => $this->passwordRules(),
            'terms' => ['accepted'],
        ])->validate();

        return DB::transaction(function () use ($validated): User {
            $user = new User;
            $user->forceFill([
                'name' => trim($validated['name']),
                'email' => $validated['email'],
                'password' => $validated['password'],
                'status' => User::STATUS_ACTIVE,
                'terms_accepted_at' => now(),
            ])->save();

            $user->assignRole('CUSTOMER');

            return $user;
        });
    }
}
