import type { Auth } from '@/types/auth';

declare module 'react' {
    interface InputHTMLAttributes<T> {
        passwordrules?: string;
    }
}

declare module '@inertiajs/core' {
    export interface InertiaConfig {
        sharedPageProps: {
            name: string;
            auth: Auth;
            sidebarOpen: boolean;
            /** Số sản phẩm yêu thích còn công khai (icon tim ở header); null khi không phải khách hàng. */
            wishlistCount: number | null;
            [key: string]: unknown;
        };
    }
}
