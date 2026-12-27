import { redirectToExpiredLogin } from '@/lib/api-form';
import { isSessionExpired } from '@/lib/auth-form';

export async function chatRequest<T>(
    url: string,
    method = 'GET',
    body?: FormData | Record<string, string | string[]>,
): Promise<T> {
    const token =
        document.cookie
            .split('; ')
            .find((c) => c.startsWith('XSRF-TOKEN='))
            ?.slice(11) ?? '';
    const form = body instanceof FormData;
    const response = await fetch(url, {
        method,
        cache: 'no-store',
        headers: {
            Accept: 'application/json',
            'X-XSRF-TOKEN': decodeURIComponent(token),
            ...(body && !form ? { 'Content-Type': 'application/json' } : {}),
        },
        body: form ? body : JSON.stringify(body),
    }).catch(() => {
        throw new Error('Mất kết nối. Vui lòng thử lại.');
    });
    if (isSessionExpired(response.status)) redirectToExpiredLogin();
    const result = (await response.json().catch(() => null)) as {
        data: T;
        errors?: Record<string, string[]>;
    } | null;
    if (!response.ok || !result) {
        if (response.status === 413)
            throw new Error('Tệp vượt quá dung lượng cho phép của máy chủ.');
        if (response.status === 422)
            throw new Error(
                result?.errors?.content?.[0] ??
                    'Tệp hoặc nội dung không hợp lệ. Kiểm tra định dạng và dung lượng.',
            );
        throw new Error(
            response.status === 403 || response.status === 404
                ? 'Không thể truy cập hội thoại này.'
                : 'Không thể cập nhật hộp thư. Vui lòng thử lại.',
        );
    }
    return result.data;
}
