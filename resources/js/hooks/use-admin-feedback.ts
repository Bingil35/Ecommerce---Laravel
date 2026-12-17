import { router } from '@inertiajs/react';
import { useEffect } from 'react';
import { toast } from 'sonner';
import {
    httpErrorMessage,
    isSessionExpired,
    NETWORK_ERROR_MESSAGE,
} from '@/lib/auth-form';

export function useAdminFeedback() {
    useEffect(
        () =>
            router.on('httpException', (event) => {
                if (isSessionExpired(event.detail.response.status)) return;
                event.preventDefault();
                toast.error(httpErrorMessage(event.detail.response));
            }),
        [],
    );
    useEffect(
        () =>
            router.on('networkError', (event) => {
                event.preventDefault();
                toast.error(NETWORK_ERROR_MESSAGE);
            }),
        [],
    );
}
