<?php

namespace App\Http\Responses;

use App\Models\User;
use App\Support\RoleHome;
use Illuminate\Http\JsonResponse;
use Laravel\Fortify\Contracts\LoginResponse as LoginResponseContract;
use Symfony\Component\HttpFoundation\Response;

/**
 * Đăng nhập thành công:
 * - JSON: 200 {"two_factor": false, "redirect": "/dashboard"}
 * - Inertia/web: chuyển hướng tới trang đã định trước (intended) hoặc trang đích theo vai trò.
 */
class LoginResponse implements LoginResponseContract
{
    public function toResponse($request): Response
    {
        /** @var User|null $user */
        $user = $request->user();
        $home = RoleHome::for($user);

        if ($request->wantsJson()) {
            return new JsonResponse([
                'two_factor' => false,
                'redirect' => $home,
            ]);
        }

        return redirect()->intended($home);
    }
}
