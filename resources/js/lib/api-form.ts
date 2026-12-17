import type { HttpResponse } from '@inertiajs/core';
import { SESSION_EXPIRED_KEY } from '@/lib/auth-config';
import {
    httpErrorMessage,
    isSessionExpired,
    NETWORK_ERROR_MESSAGE,
} from '@/lib/auth-form';
import { login } from '@/routes';

/** Tải lại hẳn trang đăng nhập (nhận CSRF token mới); trang đó hiện thông báo phiên hết hạn. */
export function redirectToExpiredLogin(): void {
    sessionStorage.setItem(SESSION_EXPIRED_KEY, String(Date.now()));
    window.location.assign(login.url());
}

/**
 * Xử lý lỗi không phải 422 cho form gọi API JSON bằng `useHttp`. Các request này không đi qua
 * bộ xử lý `httpException` toàn cục trong app.tsx nên phải tự xử lý phiên hết hạn.
 */
export function apiErrorHandlers(showError: (message: string) => void) {
    return {
        onHttpException: (response: HttpResponse) => {
            if (isSessionExpired(response.status)) {
                redirectToExpiredLogin();
                return;
            }

            showError(httpErrorMessage(response));
        },
        onNetworkError: () => showError(NETWORK_ERROR_MESSAGE),
    };
}
