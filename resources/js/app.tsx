import { createInertiaApp, router } from '@inertiajs/react';
import { Toaster } from '@/components/ui/sonner';
import { TooltipProvider } from '@/components/ui/tooltip';
import { initializeTheme } from '@/hooks/use-appearance';
import AppLayout from '@/layouts/app-layout';
import AuthLayout from '@/layouts/auth-layout';
import SettingsLayout from '@/layouts/settings/layout';
import { SESSION_EXPIRED_KEY } from '@/lib/auth-config';
import { isSessionExpired } from '@/lib/auth-form';
import { login } from '@/routes';

const appName = import.meta.env.VITE_APP_NAME || 'Laravel';

void createInertiaApp({
    title: (title) => (title ? `${title} - ${appName}` : appName),
    layout: (name) => {
        switch (true) {
            case name === 'welcome':
            case name.startsWith('storefront/'):
            case name.startsWith('legal/'):
                return null;
            case name.startsWith('auth/'):
                return AuthLayout;
            case name.startsWith('settings/'):
                return [AppLayout, SettingsLayout];
            default:
                return AppLayout;
        }
    },
    strictMode: true,
    withApp(app) {
        return (
            <TooltipProvider delayDuration={0}>
                {app}
                <Toaster />
            </TooltipProvider>
        );
    },
    progress: {
        color: '#4B5563',
    },
});

// Phiên hết hạn (401) hoặc CSRF token hết hạn (419): thay vì modal lỗi mặc định của Inertia,
// tải lại hẳn trang đăng nhập (để nhận CSRF token mới) và để trang đó hiện thông báo.
// Chỉ phục vụ trải nghiệm; quyền truy cập thật vẫn do middleware backend quyết định.
router.on('httpException', (event) => {
    if (!isSessionExpired(event.detail.response.status)) {
        return;
    }

    event.preventDefault();
    sessionStorage.setItem(SESSION_EXPIRED_KEY, String(Date.now()));
    window.location.assign(login.url());
});

// This will set light / dark mode on load...
initializeTheme();
