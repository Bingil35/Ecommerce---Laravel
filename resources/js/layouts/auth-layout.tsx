import type { AuthPanelVariant } from '@/components/auth/auth-panels';
import AuthLayoutTemplate from '@/layouts/auth/auth-kala-layout';

/**
 * Layout chung cho mọi trang `auth/*` (gán trong app.tsx).
 * Trang chọn cột trái qua `Page.layout = { panel: 'welcome' | 'journey' | 'recovery' }`.
 * `title`/`description` chỉ dùng cho trang tự không render tiêu đề (ví dụ confirm-password).
 */
export default function AuthLayout({
    title,
    description,
    panel,
    children,
}: {
    title?: string;
    description?: string;
    panel?: AuthPanelVariant;
    children: React.ReactNode;
}) {
    return (
        <AuthLayoutTemplate
            title={title}
            description={description}
            panel={panel}
        >
            {children}
        </AuthLayoutTemplate>
    );
}
