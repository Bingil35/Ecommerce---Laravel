import { Link, router, usePage } from '@inertiajs/react';
import type { LucideIcon } from 'lucide-react';
import {
    Bell,
    ChevronDown,
    Heart,
    LayoutGrid,
    MessageCircle,
    Search,
    ShoppingCart,
} from 'lucide-react';
import type { FormEvent } from 'react';
import { Avatar, AvatarFallback, AvatarImage } from '@/components/ui/avatar';
import { Button } from '@/components/ui/button';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuSeparator,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import { UserMenuContent } from '@/components/user-menu-content';
import { useInitials } from '@/hooks/use-initials';
import { parseSearch } from '@/lib/product-search';
import { cart, home, login, register, search, wishlist } from '@/routes';
import { index as catalog } from '@/routes/admin/catalog';

// Thông báo, chat thuộc story khác: chưa có API nên chưa truyền count.
// Có href thì là liên kết (giỏ hàng SCRUM-92, yêu thích SCRUM-88), chưa có thì là nút chờ story tương ứng.
function HeaderIcon({
    icon: Icon,
    label,
    count,
    href,
}: {
    icon: LucideIcon;
    label: string;
    count?: number;
    href?: string;
}) {
    const className =
        'relative inline-flex size-8 items-center justify-center rounded-full text-kala-navy transition-colors outline-none hover:bg-kala-field focus-visible:ring-2 focus-visible:ring-kala-blue sm:size-9';
    const content = (
        <>
            <Icon className="size-5" strokeWidth={1.75} />
            {count !== undefined && count > 0 && (
                <span className="absolute top-0.5 right-0.5 flex h-4 min-w-4 items-center justify-center rounded-full bg-red-500 px-1 text-[10px] leading-none font-semibold text-white">
                    {count > 99 ? '99+' : count}
                </span>
            )}
        </>
    );

    return href ? (
        <Link
            href={href}
            aria-label={label}
            title={label}
            className={className}
        >
            {content}
        </Link>
    ) : (
        <button
            type="button"
            aria-label={label}
            title={label}
            className={className}
        >
            {content}
        </button>
    );
}

function Logo() {
    return (
        <Link
            href={home()}
            className="shrink-0 rounded text-2xl font-extrabold tracking-tight text-kala-navy outline-none focus-visible:ring-2 focus-visible:ring-kala-blue"
        >
            Kala
            <span className="ml-0.5 inline-block size-1.5 -translate-y-3 rounded-full bg-kala-blue" />
        </Link>
    );
}

const SEARCH_PAGE = 'storefront/search';

/**
 * Gửi từ khóa sang /search?q=... (từ khóa mới thì bắt đầu lại, không giữ bộ lọc cũ).
 * Trên trang tìm kiếm, ô này hiện q của URL và trống khi q bị bỏ.
 */
function SearchBox() {
    const { url, component } = usePage();
    const current = component === SEARCH_PAGE ? parseSearch(url).q : '';

    const submit = (event: FormEvent<HTMLFormElement>) => {
        event.preventDefault();
        const value = new FormData(event.currentTarget).get('q');
        const q = typeof value === 'string' ? value.trim() : '';
        const target = search({ query: q ? { q } : {} }).url;
        if (component === SEARCH_PAGE) {
            // Đang ở trang tìm kiếm: chỉ đổi URL phía client, trang tự gọi lại API.
            router.push({ url: target, preserveState: true });
        } else {
            router.visit(target);
        }
    };

    return (
        <form
            role="search"
            onSubmit={submit}
            className="order-last w-full min-w-0 sm:order-none sm:w-auto sm:flex-1"
        >
            <label className="relative block">
                <span className="sr-only">Tìm kiếm sản phẩm</span>
                <Search className="pointer-events-none absolute top-1/2 left-4 size-4 -translate-y-1/2 text-kala-muted" />
                <input
                    key={current}
                    type="search"
                    name="q"
                    defaultValue={current}
                    maxLength={100}
                    placeholder="Tìm kiếm sản phẩm..."
                    className="h-10 w-full rounded-full border border-kala-field-border bg-white pr-4 pl-10 text-sm text-kala-navy outline-none placeholder:text-kala-muted/80 focus-visible:border-kala-blue focus-visible:ring-4 focus-visible:ring-kala-blue-ring/40"
                />
            </label>
        </form>
    );
}

export function StorefrontHeader() {
    const { auth, wishlistCount } = usePage().props;
    const getInitials = useInitials();
    const user = auth.user as typeof auth.user | null;
    const isAdmin = auth.roles.includes('ADMIN');

    return (
        <header className="sticky top-0 z-40 border-b border-kala-field-border/60 bg-white/95 backdrop-blur">
            <div className="mx-auto flex max-w-5xl flex-wrap items-center gap-x-3 gap-y-3 px-4 py-3">
                <Logo />
                <SearchBox />
                <div className="ml-auto flex shrink-0 items-center sm:ml-0 sm:gap-2">
                    <Link
                        href="/flash-sales"
                        className="shrink-0 text-sm font-semibold whitespace-nowrap text-rose-700"
                    >
                        Flash Sale
                    </Link>
                    <HeaderIcon icon={Bell} label="Thông báo" />
                    <HeaderIcon icon={MessageCircle} label="Tin nhắn" />
                    <HeaderIcon
                        icon={ShoppingCart}
                        label="Giỏ hàng"
                        href={cart.url()}
                    />
                    <HeaderIcon
                        icon={Heart}
                        label={
                            wishlistCount
                                ? `Yêu thích (${wishlistCount} sản phẩm)`
                                : 'Yêu thích'
                        }
                        count={wishlistCount ?? undefined}
                        href={wishlist.url()}
                    />
                    {user ? (
                        <DropdownMenu>
                            <DropdownMenuTrigger asChild>
                                <button
                                    type="button"
                                    className="ml-1 flex items-center gap-2 rounded-full py-1 pr-2 pl-1 text-sm font-medium text-kala-navy outline-none hover:bg-kala-field focus-visible:ring-2 focus-visible:ring-kala-blue"
                                >
                                    <Avatar className="size-8">
                                        <AvatarImage
                                            src={user.avatar_url ?? undefined}
                                            alt=""
                                        />
                                        <AvatarFallback className="bg-kala-panel text-xs text-kala-blue">
                                            {getInitials(user.name)}
                                        </AvatarFallback>
                                    </Avatar>
                                    <span className="hidden max-w-32 truncate md:inline">
                                        {user.name}
                                    </span>
                                    <ChevronDown className="hidden size-4 text-kala-muted md:inline" />
                                </button>
                            </DropdownMenuTrigger>
                            <DropdownMenuContent align="end" className="w-56">
                                {(auth.roles.includes('SHOP_OWNER') ||
                                    isAdmin) && (
                                    <>
                                        <DropdownMenuItem asChild>
                                            <Link href="/manage/flash-sales">
                                                Quản lý Flash Sale
                                            </Link>
                                        </DropdownMenuItem>
                                        <DropdownMenuItem asChild>
                                            <Link
                                                href={
                                                    isAdmin
                                                        ? '/manage/orders'
                                                        : '/shop-owner/orders'
                                                }
                                            >
                                                Quản lý đơn hàng
                                            </Link>
                                        </DropdownMenuItem>
                                    </>
                                )}
                                <DropdownMenuItem asChild>
                                    <Link href="/account/orders">
                                        Đơn mua của tôi
                                    </Link>
                                </DropdownMenuItem>
                                <DropdownMenuItem asChild>
                                    <Link href="/kala-xu">Kala Xu</Link>
                                </DropdownMenuItem>
                                {isAdmin && (
                                    <>
                                        <DropdownMenuItem asChild>
                                            <Link
                                                href={catalog()}
                                                className="block w-full cursor-pointer"
                                            >
                                                <LayoutGrid className="mr-2" />
                                                Quản lý nội dung
                                            </Link>
                                        </DropdownMenuItem>
                                        <DropdownMenuSeparator />
                                    </>
                                )}
                                <UserMenuContent user={user} />
                            </DropdownMenuContent>
                        </DropdownMenu>
                    ) : (
                        <div className="ml-1 flex items-center gap-2">
                            <Button
                                asChild
                                variant="ghost"
                                size="sm"
                                className="hidden text-kala-navy sm:inline-flex"
                            >
                                <Link href={login()}>Đăng nhập</Link>
                            </Button>
                            <Button
                                asChild
                                size="sm"
                                className="hidden rounded-full bg-kala-blue text-white hover:bg-kala-blue-hover sm:inline-flex"
                            >
                                <Link href={register()}>Đăng ký</Link>
                            </Button>
                            {/* Màn hẹp chỉ giữ một nút; trang đăng nhập có liên kết đăng ký. */}
                            <Button
                                asChild
                                size="sm"
                                className="rounded-full bg-kala-blue text-white hover:bg-kala-blue-hover sm:hidden"
                            >
                                <Link href={login()}>Đăng nhập</Link>
                            </Button>
                        </div>
                    )}
                </div>
            </div>
        </header>
    );
}
