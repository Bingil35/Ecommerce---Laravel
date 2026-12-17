<?php

use App\Http\Middleware\EnsureActiveUser;
use App\Http\Middleware\HandleAppearance;
use App\Http\Middleware\HandleInertiaRequests;
use App\Http\Middleware\RequireRole;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Exceptions\ThrottleRequestsException;
use Illuminate\Http\Middleware\AddLinkHeadersForPreloadedAssets;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->alias([
            'active' => EnsureActiveUser::class,
            'role' => RequireRole::class,
        ]);
        $middleware->encryptCookies(except: ['appearance', 'sidebar_state']);

        $middleware->web(append: [
            HandleAppearance::class,
            HandleInertiaRequests::class,
            AddLinkHeadersForPreloadedAssets::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );

        // Voucher errors are localized and never expose database/debug details.
        $exceptions->render(function (Throwable $e, Request $request) {
            if (! $request->is('shop-owner/coupons*', 'api/shop-owner/coupons*')) {
                return null;
            }
            $json = $request->is('api/*') || $request->expectsJson();
            if ($e instanceof ValidationException) {
                return $json ? response()->json(['success' => false, 'message' => 'Vui lòng kiểm tra thông tin đã nhập.', 'errors' => $e->errors()], 422) : null;
            }
            if ($e instanceof AuthenticationException && ! $json) {
                return null;
            }
            $status = $e instanceof AuthenticationException ? 401 : ($e instanceof HttpExceptionInterface ? $e->getStatusCode() : 500);
            $message = match ($status) {
                401 => 'Vui lòng đăng nhập để quản lý voucher.',
                403 => 'Bạn không có quyền thực hiện thao tác này.',
                404 => 'Không tìm thấy cửa hàng hoặc voucher.',
                419 => 'Phiên làm việc đã hết hạn. Vui lòng tải lại trang và đăng nhập lại.',
                429 => 'Bạn thao tác quá nhanh. Vui lòng thử lại sau.',
                default => 'Không thể xử lý yêu cầu. Vui lòng thử lại sau.',
            };

            return response()->json(['success' => false, 'message' => $message], $status);
        });

        // Thông báo tiếng Việt cho lỗi 401 / 403 / 429 khi client yêu cầu JSON.
        // Lỗi 422 do ValidationException tự xử lý (message + errors theo từng trường).
        $exceptions->render(function (AuthenticationException $e, Request $request) {
            if ($request->expectsJson()) {
                return response()->json(['message' => trans('auth.unauthenticated')], 401);
            }
        });

        $exceptions->render(function (ThrottleRequestsException $e, Request $request) {
            if ($request->expectsJson()) {
                $seconds = (int) ($e->getHeaders()['Retry-After'] ?? 60);

                return response()->json([
                    'message' => trans('auth.throttle', ['seconds' => $seconds, 'minutes' => (int) ceil($seconds / 60)]),
                    'retry_after' => $seconds,
                ], 429, $e->getHeaders());
            }
        });

        $exceptions->render(function (HttpExceptionInterface $e, Request $request) {
            if ($request->expectsJson() && $e->getStatusCode() === 403) {
                $message = $e->getMessage();

                return response()->json([
                    'message' => $message === '' ? trans('auth.forbidden') : __($message),
                ], 403, $e->getHeaders());
            }
        });
    })->create();
