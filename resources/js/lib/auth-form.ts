import type { HttpResponse } from '@inertiajs/core';
import { SESSION_EXPIRED_KEY } from '@/lib/auth-config';

/**
 * Đưa focus vào trường lỗi đầu tiên theo thứ tự hiển thị trên form.
 * `order` là danh sách id/tên trường (id của input trùng tên trường).
 */
export function focusFirstError(
    errors: Partial<Record<string, string>>,
    order: readonly string[],
): void {
    const first = order.find((field) => errors[field]);

    if (!first) {
        return;
    }

    // Đợi React render thông báo lỗi (aria-describedby) rồi mới chuyển focus.
    requestAnimationFrame(() => {
        document.getElementById(first)?.focus();
    });
}

/** 401/419 do bộ xử lý toàn cục trong app.tsx đưa về trang đăng nhập. */
export function isSessionExpired(status: number): boolean {
    return status === 401 || status === 419;
}

/** Thông báo tiếng Việt cho lỗi HTTP không phải lỗi kiểm tra dữ liệu (422). */
export function httpErrorMessage(
    response: Pick<HttpResponse, 'status'>,
): string {
    const { status } = response;

    if (status === 403) {
        return 'Bạn không có quyền thực hiện thao tác này.';
    }

    if (status === 429) {
        return 'Bạn đã thử quá nhiều lần. Vui lòng chờ một lát rồi thử lại.';
    }

    if (status === 503) {
        return 'Hệ thống đang bảo trì. Vui lòng quay lại sau ít phút.';
    }

    if (status >= 500) {
        return 'Máy chủ đang gặp sự cố. Vui lòng thử lại sau.';
    }

    return 'Không thể xử lý yêu cầu. Vui lòng tải lại trang và thử lại.';
}

export const NETWORK_ERROR_MESSAGE =
    'Không thể kết nối tới máy chủ. Vui lòng kiểm tra kết nối mạng rồi thử lại.';

/**
 * Chuyển chuỗi `passwordrules` do backend gửi (Password::defaults()->toPasswordRulesString(),
 * ví dụ "minlength: 8; required: lower; required: upper; required: digit;") thành gợi ý
 * tiếng Việt. Không tự đặt quy tắc: backend vẫn là nơi kiểm tra cuối cùng.
 */
export function passwordHint(passwordRules?: string): string | undefined {
    if (!passwordRules) {
        return undefined;
    }

    const parts: string[] = [];
    const min = /minlength:\s*(\d+)/.exec(passwordRules)?.[1];

    if (min) {
        parts.push(`tối thiểu ${min} ký tự`);
    }

    const required = [...passwordRules.matchAll(/required:\s*([a-z]+)/g)].map(
        (match) => match[1],
    );
    const labels: Record<string, string> = {
        upper: 'chữ hoa',
        lower: 'chữ thường',
        digit: 'chữ số',
        special: 'ký tự đặc biệt',
    };
    const kinds = required.map((kind) => labels[kind]).filter(Boolean);

    if (kinds.length > 0) {
        parts.push(`có ${kinds.join(', ')}`);
    }

    if (parts.length === 0) {
        return undefined;
    }

    const text = parts.join(', ');

    return `Mật khẩu ${text}.`;
}

/**
 * Có dấu "phiên vừa hết hạn" do app.tsx ghi lại hay không. Hàm thuần (chỉ đọc) để dùng được
 * làm initializer của useState dưới StrictMode; xóa dấu bằng clearSessionExpired().
 * Bỏ qua dấu cũ hơn 2 phút (ví dụ người dùng thực ra vẫn đăng nhập nên không thấy /login).
 */
export function hasRecentSessionExpiry(): boolean {
    if (typeof window === 'undefined') {
        return false;
    }

    const value = window.sessionStorage.getItem(SESSION_EXPIRED_KEY);

    return value !== null && Date.now() - Number(value) < 2 * 60 * 1000;
}

export function clearSessionExpired(): void {
    window.sessionStorage.removeItem(SESSION_EXPIRED_KEY);
}
