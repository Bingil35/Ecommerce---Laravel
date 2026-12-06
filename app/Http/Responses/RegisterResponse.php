<?php

namespace App\Http\Responses;

use App\Models\User;
use App\Support\RoleHome;
use Illuminate\Http\JsonResponse;
use Laravel\Fortify\Contracts\RegisterResponse as RegisterResponseContract;
use Symfony\Component\HttpFoundation\Response;

/**
 * Đăng ký thành công (người dùng đã được đăng nhập, email chưa xác minh):
 * - JSON: 201 {"redirect": "/dashboard", "email_verified": false}
 * - Inertia/web: chuyển tới trang đích; middleware `verified` sẽ đưa sang /email/verify.
 */
class RegisterResponse implements RegisterResponseContract
{
    public function toResponse($request): Response
    {
        /** @var User|null $user */
        $user = $request->user();
        $home = RoleHome::for($user);

        if ($request->wantsJson()) {
            return new JsonResponse([
                'redirect' => $home,
                'email_verified' => (bool) $user?->hasVerifiedEmail(),
            ], 201);
        }

        return redirect($home);
    }
}
