<?php

namespace App\Http\Middleware;

use App\Models\User;
use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * Alias `active`. Đặt ngay sau `auth` trong mọi nhóm route cần đăng nhập.
 *
 * Nếu tài khoản bị khóa (status khác ACTIVE) trong khi đang có phiên:
 * đăng xuất, hủy session, tạo CSRF token mới rồi trả lỗi:
 * - JSON:    403 {"message": "..."}
 * - Inertia: chuyển về /login với lỗi `email` trong errors bag
 * - Web:     403
 */
class EnsureActiveUser
{
    public function handle(Request $request, Closure $next): Response
    {
        /** @var User|null $user */
        $user = $request->user();

        if ($user === null || $user->isActive()) {
            return $next($request);
        }

        Auth::guard(config('fortify.guard', 'web'))->logout();

        if ($request->hasSession()) {
            $request->session()->invalidate();
            $request->session()->regenerateToken();
        }

        $message = trans('auth.inactive');

        if ($request->expectsJson()) {
            return new JsonResponse(['message' => $message], 403);
        }

        if ($request->header('X-Inertia')) {
            return redirect()->route('login')->withErrors(['email' => $message]);
        }

        abort(403, $message);
    }
}
