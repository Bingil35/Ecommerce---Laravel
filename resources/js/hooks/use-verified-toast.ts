import { router } from '@inertiajs/react';
import { useEffect } from 'react';
import { toast } from 'sonner';

/**
 * Sau khi bấm link xác minh hợp lệ, backend (VerifyEmailResponse) chuyển tới trang đích
 * theo vai trò kèm `?verified=1`. Hook này hiện thông báo thành công đúng một lần cho mỗi URL.
 */
export function useVerifiedToast(): void {
    useEffect(() => {
        let lastShownFor: string | null = null;

        const check = (url: string) => {
            const parsed = new URL(url, window.location.origin);

            if (
                parsed.searchParams.get('verified') !== '1' ||
                lastShownFor === parsed.href
            ) {
                return;
            }

            lastShownFor = parsed.href;
            toast.success('Email của bạn đã được xác minh thành công.');
        };

        check(window.location.href);

        return router.on('navigate', (event) => {
            check(event.detail.page.url);
        });
    }, []);
}
