import { Link, usePage } from '@inertiajs/react';
import { MapPin, Palette, ShieldCheck, UserRound } from 'lucide-react';
import type { PropsWithChildren } from 'react';
import { Button } from '@/components/ui/button';
import { useCurrentUrl } from '@/hooks/use-current-url';
import { cn, toUrl } from '@/lib/utils';
import { addresses as addressBook } from '@/routes/account';
import { edit as editAppearance } from '@/routes/appearance';
import { edit } from '@/routes/profile';
import { edit as editSecurity } from '@/routes/security';
import type { NavItem } from '@/types';

const sidebarNavItems: NavItem[] = [
    {
        title: 'Hồ sơ',
        href: edit(),
        icon: UserRound,
    },
    {
        title: 'Bảo mật',
        href: editSecurity(),
        icon: ShieldCheck,
    },
    {
        title: 'Giao diện',
        href: editAppearance(),
        icon: Palette,
    },
];

export default function SettingsLayout({ children }: PropsWithChildren) {
    const { isCurrentOrParentUrl } = useCurrentUrl();
    const { auth } = usePage().props;
    const navItems = auth.roles.some(
        (role) => role === 'CUSTOMER' || role === 'ADMIN',
    )
        ? [
              ...sidebarNavItems.slice(0, 1),
              { title: 'Địa chỉ nhận hàng', href: addressBook(), icon: MapPin },
              ...sidebarNavItems.slice(1),
          ]
        : sidebarNavItems;

    return (
        <div className="mx-auto w-full max-w-6xl min-w-0 px-4 py-6 sm:px-6 sm:py-8 lg:px-8">
            <header className="mb-6">
                <h1 className="text-2xl font-semibold tracking-tight text-slate-900 dark:text-slate-100">
                    Cài đặt tài khoản
                </h1>
                <p className="mt-2 text-sm leading-6 text-slate-500 dark:text-slate-400">
                    Quản lý thông tin cá nhân và các tùy chọn tài khoản của bạn.
                </p>
            </header>

            <div className="grid min-w-0 items-start gap-5 lg:grid-cols-[200px_minmax(0,1fr)] lg:gap-7">
                <aside className="min-w-0 rounded-2xl border border-slate-200 bg-white p-3 shadow-sm dark:border-slate-800 dark:bg-slate-900">
                    <nav
                        className="flex gap-1 overflow-x-auto lg:flex-col"
                        aria-label="Cài đặt tài khoản"
                    >
                        {navItems.map((item, index) => (
                            <Button
                                key={`${toUrl(item.href)}-${index}`}
                                size="sm"
                                variant="ghost"
                                asChild
                                className={cn(
                                    'h-11 shrink-0 justify-start gap-2 rounded-xl px-3 text-slate-600 hover:bg-slate-50 lg:w-full dark:text-slate-300 dark:hover:bg-slate-800',
                                    isCurrentOrParentUrl(item.href) &&
                                        'bg-indigo-50 text-indigo-700 hover:bg-indigo-50 dark:bg-indigo-950 dark:text-indigo-200 dark:hover:bg-indigo-950',
                                )}
                            >
                                <Link
                                    href={item.href}
                                    aria-current={
                                        isCurrentOrParentUrl(item.href)
                                            ? 'page'
                                            : undefined
                                    }
                                >
                                    {item.icon && (
                                        <item.icon
                                            className="size-4"
                                            aria-hidden="true"
                                        />
                                    )}
                                    {item.title}
                                </Link>
                            </Button>
                        ))}
                    </nav>
                </aside>

                <div className="min-w-0 space-y-6">{children}</div>
            </div>
        </div>
    );
}
