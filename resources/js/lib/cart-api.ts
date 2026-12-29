import { redirectToExpiredLogin } from '@/lib/api-form';
import { isSessionExpired, NETWORK_ERROR_MESSAGE } from '@/lib/auth-form';

/** Lỗi gọi API giỏ hàng: message đã là tiếng Việt, errors là lỗi 422 theo từng trường. */
export class CartApiError extends Error {
    constructor(
        message: string,
        public readonly errors: Record<string, string> = {},
    ) {
        super(message);
        this.name = 'CartApiError';
    }
}

function csrfToken(): string {
    const cookie = document.cookie
        .split('; ')
        .find((item) => item.startsWith('XSRF-TOKEN='));

    return cookie ? decodeURIComponent(cookie.slice('XSRF-TOKEN='.length)) : '';
}

function fallbackMessage(status: number): string {
    if (status === 403) {
        return 'Tài khoản chưa đủ điều kiện mua hàng. Vui lòng kiểm tra trạng thái tài khoản và xác minh email.';
    }
    if (status === 429) {
        return 'Bạn thao tác quá nhanh. Vui lòng chờ một lát rồi thử lại.';
    }
    if (status >= 500) {
        return 'Máy chủ đang gặp sự cố. Vui lòng thử lại sau.';
    }

    return 'Không thể xử lý yêu cầu. Vui lòng tải lại trang và thử lại.';
}

/**
 * Gọi /api/customer/* bằng phiên đăng nhập và CSRF cookie (cùng domain).
 * Phiên hết hạn (401/419) thì về trang đăng nhập như các form khác.
 * Phản hồi 204 (không có nội dung, như các DELETE của wishlist) trả undefined.
 */
export async function cartRequest<T>(
    url: string,
    method: 'GET' | 'POST' | 'PUT' | 'PATCH' | 'DELETE' = 'GET',
    body?: Record<string, unknown>,
    extraHeaders?: Record<string, string>,
): Promise<T> {
    let response: Response;

    try {
        response = await fetch(url, {
            method,
            credentials: 'same-origin',
            headers: {
                ...extraHeaders,
                Accept: 'application/json',
                ...(method !== 'GET' ? { 'X-XSRF-TOKEN': csrfToken() } : {}),
                ...(body ? { 'Content-Type': 'application/json' } : {}),
            },
            ...(body ? { body: JSON.stringify(body) } : {}),
        });
    } catch {
        throw new CartApiError(NETWORK_ERROR_MESSAGE);
    }

    if (isSessionExpired(response.status)) {
        redirectToExpiredLogin();
        throw new CartApiError(
            'Phiên đăng nhập đã hết hạn. Vui lòng đăng nhập lại.',
        );
    }

    if (response.status === 204) {
        return undefined as T;
    }

    const payload = (await response.json().catch(() => null)) as {
        success?: boolean;
        message?: string;
        errors?: Record<string, string[]>;
        data?: T;
    } | null;

    if (!response.ok || payload?.success !== true) {
        const errors: Record<string, string> = {};
        for (const [field, messages] of Object.entries(payload?.errors ?? {})) {
            if (Array.isArray(messages) && typeof messages[0] === 'string') {
                errors[field] = messages[0];
            }
        }
        // 404/422 có thông báo tiếng Việt từ API; lỗi khác dùng câu chung, không lộ lỗi máy chủ.
        const message =
            Object.values(errors)[0] ??
            ([404, 409, 422].includes(response.status) && payload?.message
                ? payload.message
                : fallbackMessage(response.status));

        throw new CartApiError(message, errors);
    }

    return payload.data as T;
}

export function errorMessage(error: unknown): string {
    return error instanceof CartApiError
        ? error.message
        : 'Không thể xử lý yêu cầu. Vui lòng thử lại.';
}
