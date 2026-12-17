import { useCallback, useEffect, useState } from 'react';

export type PublicApiError = {
    status: number | null;
    message: string;
    /** Lỗi 422 theo từng tham số, dạng Laravel: { priceMax: ['...'] }. */
    errors?: Record<string, string[]>;
};

type Result<T> = {
    key: string;
    data: T | null;
    error: PublicApiError | null;
};

const FALLBACK_MESSAGE = 'Không tải được dữ liệu. Vui lòng thử lại.';

async function request<T>(url: string, signal: AbortSignal): Promise<T> {
    let response: Response;
    try {
        response = await fetch(url, {
            headers: { Accept: 'application/json' },
            signal,
        });
    } catch (error) {
        if (signal.aborted) {
            throw error;
        }
        throw {
            status: null,
            message: 'Không kết nối được máy chủ. Kiểm tra mạng và thử lại.',
        } satisfies PublicApiError;
    }

    const body = (await response.json().catch(() => null)) as {
        success?: boolean;
        message?: string;
        errors?: Record<string, string[]>;
        data?: T;
    } | null;
    if (!response.ok || !body?.success) {
        // Chỉ hiện thông báo của API cho lỗi phía người dùng (404, 422, 429).
        const message =
            response.status < 500 && body?.message
                ? body.message
                : FALLBACK_MESSAGE;
        throw {
            status: response.status,
            message,
            errors: response.status === 422 ? body?.errors : undefined,
        } satisfies PublicApiError;
    }

    return body.data as T;
}

/**
 * GET một endpoint /api/public/*; tự hủy khi url đổi hoặc rời trang, nên phản hồi cũ đến muộn bị bỏ qua.
 * previousData là lần tải thành công gần nhất (của url bất kỳ), để giữ nội dung cũ trong lúc tải url mới.
 */
export function usePublicApi<T>(url: string) {
    const [attempt, setAttempt] = useState(0);
    const key = `${attempt}:${url}`;
    const [result, setResult] = useState<Result<T> | null>(null);
    const [previousData, setPreviousData] = useState<T | null>(null);

    useEffect(() => {
        const controller = new AbortController();
        request<T>(url, controller.signal).then(
            (data) => {
                setResult({ key, data, error: null });
                setPreviousData(data);
            },
            (error: unknown) => {
                if (controller.signal.aborted) {
                    return;
                }
                setResult({
                    key,
                    data: null,
                    error:
                        error && typeof error === 'object' && 'message' in error
                            ? (error as PublicApiError)
                            : { status: null, message: FALLBACK_MESSAGE },
                });
            },
        );

        return () => controller.abort();
    }, [key, url]);

    const retry = useCallback(() => setAttempt((n) => n + 1), []);
    const current = result?.key === key ? result : null;

    return {
        data: current?.data ?? null,
        error: current?.error ?? null,
        loading: current === null,
        previousData,
        retry,
    };
}
