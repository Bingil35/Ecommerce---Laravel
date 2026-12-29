import { Link, usePage } from '@inertiajs/react';
import {
    BookOpen,
    ClipboardCheck,
    ClipboardList,
    FolderGit2,
    LayoutGrid,
    MessageSquareText,
    Package,
    Store,
    TicketPercent,
    Users,
} from 'lucide-react';
import AppLogo from '@/components/app-logo';
import { NavFooter } from '@/components/nav-footer';
import { NavMain } from '@/components/nav-main';
import { NavUser } from '@/components/nav-user';
import {
    Sidebar,
    SidebarContent,
    SidebarFooter,
    SidebarHeader,
    SidebarMenu,
    SidebarMenuButton,
    SidebarMenuItem,
} from '@/components/ui/sidebar';
import { home, shopRegistration } from '@/routes';
import { index as catalog } from '@/routes/admin/catalog';
import { index as reviews } from '@/routes/admin/product-reviews';
import { index as managedShops } from '@/routes/admin/shops';
import { index as managedUsers } from '@/routes/admin/users';
import { index as coupons } from '@/routes/shop-owner/coupons';
import { index as orders } from '@/routes/shop-owner/orders';
import { index as products } from '@/routes/shop-owner/products';
import { index as shopReviews } from '@/routes/shop-owner/reviews';
import { edit as editShop } from '@/routes/shop-owner/shop';
import type { NavItem } from '@/types';

const mainNavItems: NavItem[] = [
    {
        title: 'Trang chủ',
        href: home(),
        icon: LayoutGrid,
    },
];

const footerNavItems: NavItem[] = [
    {
        title: 'Repository',
        href: 'https://github.com/laravel/react-starter-kit',
        icon: FolderGit2,
    },
    {
        title: 'Documentation',
        href: 'https://laravel.com/docs/starter-kits#react',
        icon: BookOpen,
    },
];

export function AppSidebar() {
    const { auth } = usePage().props;
    const items = auth.roles.includes('SHOP_OWNER')
        ? [
              ...mainNavItems,
              { title: 'Cửa hàng của tôi', href: editShop(), icon: Store },
              { title: 'Danh mục sản phẩm', href: products(), icon: Package },
              {
                  title: 'Đơn hàng của shop',
                  href: orders(),
                  icon: ClipboardList,
              },
              {
                  title: 'Đánh giá sản phẩm',
                  href: shopReviews(),
                  icon: MessageSquareText,
              },
              {
                  title: 'Voucher của shop',
                  href: coupons(),
                  icon: TicketPercent,
              },
          ]
        : [...mainNavItems];
    if (auth.roles.includes('SHOP_OWNER') || auth.roles.includes('ADMIN')) {
        items.push({
            title: 'Flash Sale',
            href: '/manage/flash-sales',
            icon: TicketPercent,
        });
    }
    if (auth.roles.includes('ADMIN')) {
        items.push({
            title: 'Quản lý đơn hàng',
            href: '/manage/orders',
            icon: Package,
        });
        items.push({
            title: 'Đánh giá sau mua',
            href: '/admin/customer-reviews',
            icon: ClipboardCheck,
        });
    }
    if (
        auth.roles.includes('CUSTOMER') &&
        !auth.roles.includes('SHOP_OWNER') &&
        !auth.roles.includes('ADMIN')
    ) {
        items.push({
            title: 'Đăng ký bán hàng',
            href: shopRegistration(),
            icon: Store,
        });
    }

    if (auth.roles.includes('ADMIN')) {
        items.push({
            title: 'Quản lý tài khoản',
            href: managedUsers(),
            icon: Users,
        });
        items.push({
            title: 'Quản lý cửa hàng',
            href: managedShops(),
            icon: Store,
        });
        items.push({ title: 'Quản lý nội dung', href: catalog(), icon: Store });
        items.push({
            title: 'Duyệt sản phẩm',
            href: reviews(),
            icon: ClipboardCheck,
        });
    }

    return (
        <Sidebar collapsible="icon" variant="inset">
            <SidebarHeader>
                <SidebarMenu>
                    <SidebarMenuItem>
                        <SidebarMenuButton size="lg" asChild>
                            <Link href={home()} prefetch>
                                <AppLogo />
                            </Link>
                        </SidebarMenuButton>
                    </SidebarMenuItem>
                </SidebarMenu>
            </SidebarHeader>

            <SidebarContent>
                <NavMain items={items} />
            </SidebarContent>

            <SidebarFooter>
                <NavFooter items={footerNavItems} className="mt-auto" />
                <NavUser />
            </SidebarFooter>
        </Sidebar>
    );
}
