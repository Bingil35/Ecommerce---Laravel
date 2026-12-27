import { Link, router, usePage } from '@inertiajs/react';
import { History, LogOut, Package, Settings } from 'lucide-react';
import {
    DropdownMenuGroup,
    DropdownMenuItem,
    DropdownMenuLabel,
    DropdownMenuSeparator,
} from '@/components/ui/dropdown-menu';
import { UserInfo } from '@/components/user-info';
import { useCurrentUrl } from '@/hooks/use-current-url';
import { useMobileNavigation } from '@/hooks/use-mobile-navigation';
import { logout, recentlyViewed } from '@/routes';
import { orders } from '@/routes/account';
import { edit } from '@/routes/profile';
import type { User } from '@/types';

type Props = {
    user: User;
};

export function UserMenuContent({ user }: Props) {
    const cleanup = useMobileNavigation();
    // Đơn hàng của khách (SCRUM-96): chỉ hiện cho tài khoản mua hàng; quyền thật kiểm tra ở backend.
    const isCustomer = usePage().props.auth.roles.includes('CUSTOMER');
    const { isCurrentUrl } = useCurrentUrl();
    const onRecentlyViewed = isCurrentUrl(recentlyViewed());

    const handleLogout = () => {
        cleanup();
        router.flushAll();
    };

    return (
        <>
            <DropdownMenuLabel className="p-0 font-normal">
                <div className="flex items-center gap-2 px-1 py-1.5 text-left text-sm">
                    <UserInfo user={user} showEmail={true} />
                </div>
            </DropdownMenuLabel>
            <DropdownMenuSeparator />
            <DropdownMenuGroup>
                {isCustomer && (
                    <DropdownMenuItem asChild>
                        <Link
                            className="block w-full cursor-pointer"
                            href={orders()}
                            onClick={cleanup}
                        >
                            <Package className="mr-2" />
                            Đơn hàng của tôi
                        </Link>
                    </DropdownMenuItem>
                )}
                <DropdownMenuItem asChild>
                    <Link
                        className="block w-full cursor-pointer"
                        href={edit()}
                        prefetch
                        onClick={cleanup}
                    >
                        <Settings className="mr-2" />
                        Settings
                    </Link>
                </DropdownMenuItem>
                {/* Sản phẩm đã xem (SCRUM-88): chỉ khách hàng có lịch sử xem; API kiểm tra quyền. */}
                {isCustomer && (
                    <DropdownMenuItem asChild>
                        <Link
                            className="block w-full cursor-pointer aria-[current=page]:bg-accent aria-[current=page]:font-medium"
                            href={recentlyViewed()}
                            onClick={cleanup}
                            aria-current={onRecentlyViewed ? 'page' : undefined}
                        >
                            <History className="mr-2" />
                            Sản phẩm đã xem
                        </Link>
                    </DropdownMenuItem>
                )}
            </DropdownMenuGroup>
            <DropdownMenuSeparator />
            <DropdownMenuItem asChild>
                <Link
                    className="block w-full cursor-pointer"
                    href={logout()}
                    as="button"
                    onClick={handleLogout}
                    data-test="logout-button"
                >
                    <LogOut className="mr-2" />
                    Đăng xuất
                </Link>
            </DropdownMenuItem>
        </>
    );
}
