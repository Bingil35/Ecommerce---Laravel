<?php

namespace App\Http\Responses;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response;

/**
 * Phản hồi khi vượt giới hạn tần suất (RateLimiter) của các route xác thực.
 * Header Retry-After / X-RateLimit-* do Laravel tính sẵn luôn được gửi kèm.
 *
 * - JSON: 429 {"message": "...", "errors": {"<field>": ["..."]}, "retry_after": <giây>}
 * - Inertia (header X-Inertia): 302 quay lại trang trước với lỗi trong errors bag, vì
 *   Inertia không hiển thị được phản hồi 429 thuần mà sẽ bật modal lỗi. Trình duyệt tự đi
 *   theo redirect nên frontend không đọc được header Retry-After; số giây chờ được gửi kèm
 *   qua Inertia flash `retry_after` = {"field": "<field>", "seconds": <giây>} để đếm ngược.
 * - Web thường: 429 kèm thông báo dạng văn bản.
 */
class TooManyAttemptsResponse
{
    /**
     * @param  array<string, int|string>  $headers
     */
    public static function make(Request $request, array $headers, string $field = 'email'): Response
    {
        $seconds = (int) ($headers['Retry-After'] ?? 60);
        $message = trans('auth.throttle', [
            'seconds' => $seconds,
            'minutes' => (int) ceil($seconds / 60),
        ]);

        if ($request->expectsJson()) {
            return new JsonResponse([
                'message' => $message,
                'errors' => [$field => [$message]],
                'retry_after' => $seconds,
            ], 429, $headers);
        }

        if ($request->header('X-Inertia')) {
            Inertia::flash('retry_after', ['field' => $field, 'seconds' => $seconds]);

            return back()
                ->withInput($request->except('password', 'password_confirmation'))
                ->withErrors([$field => $message])
                ->withHeaders($headers);
        }

        return response($message, 429, $headers);
    }
}
