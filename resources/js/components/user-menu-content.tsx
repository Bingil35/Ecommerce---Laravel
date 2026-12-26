import { Link, router, usePage } from '@inertiajs/react';
import { LogOut, MessageSquareText, Package, Settings } from 'lucide-react';
import {
    DropdownMenuGroup,
    DropdownMenuItem,
    DropdownMenuLabel,
    DropdownMenuSeparator,
} from '@/components/ui/dropdown-menu';
import { UserInfo } from '@/components/user-info';
import { useMobileNavigation } from '@/hooks/use-mobile-navigation';
import { logout } from '@/routes';
import { inbox, orders } from '@/routes/account';
import { edit } from '@/routes/profile';
import type { User } from '@/types';

type Props = {
    user: User;
};

export function UserMenuContent({ user }: Props) {
    const cleanup = useMobileNavigation();
    // Đơn hàng của khách (SCRUM-96): chỉ hiện cho tài khoản mua hàng; quyền thật kiểm tra ở backend.
    const isCustomer = usePage().props.auth.roles.includes('CUSTOMER');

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
                        <Link href={inbox()} onClick={cleanup}>
                            <MessageSquareText />
                            Hộp thư của tôi
                        </Link>
                    </DropdownMenuItem>
                )}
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
