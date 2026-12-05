import { Link } from '@inertiajs/react';
import type { ReactNode } from 'react';
import { AuthHeading } from '@/components/auth/auth-form';
import type { AuthPanelVariant } from '@/components/auth/auth-panels';
import { AuthPanel } from '@/components/auth/auth-panels';
import { KalaLogo } from '@/components/auth/kala-brand';
import { home } from '@/routes';

/**
 * Khung 2 cột cho các màn xác thực (docs/design/auth/01-dang-nhap.png):
 * thẻ bo góc lớn giữa trang, trái là bảng giới thiệu nền xanh nhạt, phải là form.
 * Mobile trước: dưới `lg` cột trái bị ẩn, logo Kala hiện ở đầu form.
 */
export default function AuthKalaLayout({
    children,
    panel = 'welcome',
    title,
    description,
}: {
    children: ReactNode;
    panel?: AuthPanelVariant;
    title?: string;
    description?: string;
}) {
    return (
        // Màn xác thực theo thiết kế sáng; `color-scheme` giữ ô nhập/checkbox của trình duyệt ở chế độ sáng.
        <div className="flex min-h-svh items-center justify-center bg-kala-page px-4 py-6 [color-scheme:light] sm:px-6 sm:py-10">
            <div className="grid w-full max-w-5xl overflow-hidden rounded-3xl bg-white shadow-xl shadow-kala-navy/5 lg:grid-cols-2">
                <aside className="hidden flex-col bg-kala-panel p-10 lg:flex xl:p-12">
                    <AuthPanel variant={panel} />
                </aside>

                <main className="flex flex-col justify-center px-6 py-10 sm:px-12 sm:py-14 xl:px-14">
                    <div className="mx-auto w-full max-w-sm">
                        <Link
                            href={home()}
                            className="mb-8 inline-block rounded-md outline-none focus-visible:ring-2 focus-visible:ring-kala-blue lg:hidden"
                            aria-label="Kala - Trang chủ"
                        >
                            <KalaLogo />
                        </Link>
                        {title && (
                            <div className="mb-8">
                                <AuthHeading
                                    title={title}
                                    description={description}
                                />
                            </div>
                        )}
                        {children}
                    </div>
                </main>
            </div>
        </div>
    );
}
