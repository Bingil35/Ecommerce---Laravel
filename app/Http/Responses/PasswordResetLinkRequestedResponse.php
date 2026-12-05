<?php

namespace App\Http\Responses;

use Illuminate\Http\JsonResponse;
use Laravel\Fortify\Contracts\FailedPasswordResetLinkRequestResponse;
use Laravel\Fortify\Contracts\SuccessfulPasswordResetLinkRequestResponse;
use Symfony\Component\HttpFoundation\Response;

/**
 * Phản hồi cho POST /forgot-password, dùng cho cả trường hợp thành công lẫn thất bại.
 *
 * Broker trả về một trong các trạng thái: đã gửi (RESET_LINK_SENT), email không tồn tại
 * (INVALID_USER), hoặc gửi lại quá sớm (RESET_THROTTLED, chỉ xảy ra với email CÓ tồn tại).
 * Cả ba đều được trả về cùng một phản hồi để không thể dùng form này dò email.
 *
 * - JSON: 200 {"message": "..."}
 * - Inertia/web: quay lại trang trước với flash `status`.
 */
class PasswordResetLinkRequestedResponse implements FailedPasswordResetLinkRequestResponse, SuccessfulPasswordResetLinkRequestResponse
{
    public function toResponse($request): Response
    {
        $message = trans('passwords.sent');

        return $request->wantsJson()
            ? new JsonResponse(['message' => $message])
            : back()->with('status', $message);
    }
}
