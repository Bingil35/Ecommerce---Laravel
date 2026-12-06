import { router } from '@inertiajs/react';
import { useEffect, useRef, useState } from 'react';

type RetryAfterFlash = { field: string; seconds: number };

type Lockout = { field: string; until: number };

/**
 * Đếm ngược khi backend giới hạn tần suất (429).
 *
 * Với Inertia, backend đổi 429 thành redirect quay lại kèm lỗi trong trường và flash
 * `retry_after` = { field, seconds } (xem App\Http\Responses\TooManyAttemptsResponse).
 * Hook lắng nghe flash đó, trả về số giây còn lại, và gọi `onExpire(field)` khi hết giờ
 * để form xóa thông báo lỗi cũ (chứa số giây tại thời điểm bị khóa).
 */
export function useRetryCountdown(onExpire?: (field: string) => void) {
    const [lockout, setLockout] = useState<Lockout | null>(null);
    const [now, setNow] = useState(() => Date.now());
    const onExpireRef = useRef(onExpire);

    useEffect(() => {
        onExpireRef.current = onExpire;
    }, [onExpire]);

    useEffect(() => {
        return router.on('flash', (event) => {
            const data = (event as CustomEvent).detail?.flash?.retry_after as
                | RetryAfterFlash
                | undefined;

            if (!data || !(data.seconds > 0)) {
                return;
            }

            const start = Date.now();
            setNow(start);
            setLockout({
                field: data.field,
                until: start + data.seconds * 1000,
            });
        });
    }, []);

    useEffect(() => {
        if (!lockout) {
            return;
        }

        const timer = window.setInterval(() => {
            const current = Date.now();
            setNow(current);

            if (current >= lockout.until) {
                window.clearInterval(timer);
                setLockout(null);
                onExpireRef.current?.(lockout.field);
            }
        }, 1000);

        return () => window.clearInterval(timer);
    }, [lockout]);

    const seconds = lockout
        ? Math.max(0, Math.ceil((lockout.until - now) / 1000))
        : 0;
    const active = lockout !== null && seconds > 0;

    return {
        active,
        seconds,
        field: active ? lockout.field : null,
    };
}

/** "1 phút 05 giây" / "42 giây" */
export function formatWait(seconds: number): string {
    if (seconds < 60) {
        return `${seconds} giây`;
    }

    const minutes = Math.floor(seconds / 60);
    const rest = seconds % 60;

    return rest === 0
        ? `${minutes} phút`
        : `${minutes} phút ${String(rest).padStart(2, '0')} giây`;
}
