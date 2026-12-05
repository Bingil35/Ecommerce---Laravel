<?php

namespace App\Http\Responses;

use App\Models\User;
use App\Support\RoleHome;
use Illuminate\Http\JsonResponse;
use Laravel\Fortify\Contracts\VerifyEmailResponse as VerifyEmailResponseContract;
use Symfony\Component\HttpFoundation\Response;

/**
 * Xác minh email thành công (hoặc đã xác minh từ trước):
 * - JSON: 204
 * - Inertia/web: chuyển tới trang đích theo vai trò kèm ?verified=1
 */
class VerifyEmailResponse implements VerifyEmailResponseContract
{
    public function toResponse($request): Response
    {
        if ($request->wantsJson()) {
            return new JsonResponse('', 204);
        }

        /** @var User|null $user */
        $user = $request->user();

        return redirect()->intended(RoleHome::for($user).'?verified=1');
    }
}
