import { Head, Link } from '@inertiajs/react';
import {
    Bell,
    ChevronLeft,
    ChevronRight,
    ImageOff,
    MessageSquareText,
    Package,
} from 'lucide-react';
import {
    OrderStatusBadge,
    formatDateTime,
} from '@/components/storefront/order-status-badge';
import { StorefrontShell } from '@/components/storefront/storefront-shell';
import { formatNumber, formatPrice } from '@/lib/storefront';
import { cn } from '@/lib/utils';
import { products } from '@/routes';
import { orders as ordersPage } from '@/routes/account';
import { show } from '@/routes/account/orders';
import { show as productPage } from '@/routes/products';
import type { OrderPage, OrderStatus, ReviewNotification } from '@/types';

export default function Orders({
    orders,
    status,
    statuses,
    updates,
    reviewUpdates,
}: {
    orders: OrderPage;
    status: OrderStatus | null;
    statuses: { value: OrderStatus; label: string }[];
    updates: {
        id: string;
        orderId: string;
        title: string;
        content: string;
        createdAt: string | null;
    }[];
    reviewUpdates: ReviewNotification[];
}) {
    const { page, lastPage, total } = orders.pagination;
    const href = (target: { status?: OrderStatus | null; page?: number }) =>
        ordersPage({
            query: {
                ...(target.status ? { status: target.status } : {}),
                ...(target.page && target.page > 1
                    ? { page: target.page }
                    : {}),
            },
        });
    const tabs: { value: OrderStatus | null; label: string }[] = [
        { value: null, label: 'Tất cả' },
        ...statuses,
    ];

    return (
        <>
            <Head title="Đơn hàng của tôi" />
            <StorefrontShell>
                <section aria-labelledby="orders-title" className="space-y-5">
                    <h1
                        id="orders-title"
                        className="text-2xl font-bold text-kala-navy"
                    >
                        Đơn hàng của tôi
                    </h1>

                    {updates.length > 0 && (
                        <section
                            aria-label="Thông báo đơn hàng"
                            className="rounded-xl bg-white px-4 py-3"
                        >
                            <h2 className="flex items-center gap-2 font-semibold text-kala-navy">
                                <Bell
                                    className="size-4 text-kala-blue"
                                    aria-hidden="true"
                                />{' '}
                                Cập nhật đơn hàng
                            </h2>
                            <ul className="mt-2 divide-y divide-kala-field-border/60">
                                {updates.map((update) => (
                                    <li key={update.id}>
                                        <Link
                                            href={show(update.orderId)}
                                            className="block rounded py-2 text-sm hover:bg-kala-page"
                                        >
                                            <span className="flex flex-wrap items-baseline justify-between gap-x-4">
                                                <span className="font-medium text-kala-blue">
                                                    {update.title}
                                                </span>
                                                <span className="text-xs text-kala-muted">
                                                    {formatDateTime(
                                                        update.createdAt,
                                                    )}
                                                </span>
                                            </span>
                                            <span className="text-kala-navy">
                                                {update.content}
                                            </span>
                                        </Link>
                                    </li>
                                ))}
                            </ul>
                        </section>
                    )}

                    {reviewUpdates.length > 0 && (
                        <section
                            aria-label="Phản hồi đánh giá"
                            className="rounded-xl bg-white px-4 py-3"
                        >
                            <h2 className="flex items-center gap-2 font-semibold text-kala-navy">
                                <MessageSquareText
                                    className="size-4 text-kala-blue"
                                    aria-hidden="true"
                                />{' '}
                                Phản hồi đánh giá
                            </h2>
                            <ul className="mt-2 divide-y divide-kala-field-border/60">
                                {reviewUpdates.map((update) => {
                                    const body = (
                                        <>
                                            <span className="flex flex-wrap items-baseline justify-between gap-x-4">
                                                <span className="font-medium text-kala-blue">
                                                    {update.title}
                                                </span>
                                                <span className="text-xs text-kala-muted">
                                                    {formatDateTime(
                                                        update.createdAt,
                                                    )}
                                                </span>
                                            </span>
                                            <span className="text-kala-navy">
                                                {update.content}
                                            </span>
                                        </>
                                    );

                                    return (
                                        <li key={update.id}>
                                            {update.product.slug ? (
                                                <Link
                                                    href={`${productPage.url(update.product.slug)}#product-reviews`}
                                                    className="block rounded py-2 text-sm hover:bg-kala-page"
                                                >
                                                    {body}
                                                </Link>
                                            ) : (
                                                <div className="py-2 text-sm">
                                                    {body}
                                                </div>
                                            )}
                                        </li>
                                    );
                                })}
                            </ul>
                        </section>
                    )}

                    <nav
                        aria-label="Lọc theo trạng thái"
                        className="flex gap-1 overflow-x-auto rounded-xl bg-white p-1"
                    >
                        {tabs.map((tab) => (
                            <Link
                                key={tab.value ?? 'all'}
                                href={href({ status: tab.value })}
                                aria-current={
                                    status === tab.value ? 'page' : undefined
                                }
                                className={cn(
                                    'shrink-0 rounded-lg px-3 py-2 text-sm font-medium outline-none focus-visible:ring-2 focus-visible:ring-kala-blue',
                                    status === tab.value
                                        ? 'bg-kala-blue text-white'
                                        : 'text-kala-navy hover:bg-kala-field',
                                )}
                            >
                                {tab.label}
                            </Link>
                        ))}
                    </nav>

                    {orders.items.length === 0 ? (
                        <div className="flex flex-col items-center gap-3 rounded-xl bg-white px-6 py-14 text-center">
                            <Package
                                className="size-10 text-kala-muted"
                                aria-hidden="true"
                            />
                            <p className="text-kala-navy">
                                {status || page > 1
                                    ? 'Không có đơn hàng nào ở mục này.'
                                    : 'Bạn chưa có đơn hàng nào.'}
                            </p>
                            <Link
                                href={products()}
                                className="rounded-full bg-kala-blue px-5 py-2 text-sm font-medium text-white hover:bg-kala-blue-hover"
                            >
                                Mua sắm ngay
                            </Link>
                        </div>
                    ) : (
                        <ul className="space-y-4">
                            {orders.items.map((order) => (
                                <li
                                    key={order.id}
                                    className="overflow-hidden rounded-xl bg-white"
                                >
                                    <Link
                                        href={show(order.id)}
                                        aria-label={`Xem đơn ${order.orderCode}`}
                                        className="block outline-none hover:bg-kala-page/60 focus-visible:ring-2 focus-visible:ring-kala-blue"
                                    >
                                        <span className="flex flex-wrap items-center justify-between gap-2 border-b border-kala-field-border/60 px-4 py-3 text-sm">
                                            <span className="font-semibold text-kala-navy">
                                                {order.orderCode}
                                            </span>
                                            <span className="text-kala-muted">
                                                {formatDateTime(
                                                    order.createdAt,
                                                )}
                                            </span>
                                        </span>
                                        {order.suborders.map((suborder) => (
                                            <span
                                                key={suborder.id}
                                                className="block space-y-2 border-b border-kala-field-border/40 px-4 py-3 last:border-b-0"
                                            >
                                                <span className="flex items-center justify-between gap-2">
                                                    <span className="truncate text-sm font-medium text-kala-navy">
                                                        {suborder.shop.name}
                                                    </span>
                                                    <OrderStatusBadge
                                                        status={suborder.status}
                                                        label={
                                                            suborder.statusLabel
                                                        }
                                                    />
                                                </span>
                                                {suborder.items.map(
                                                    (item, index) => (
                                                        <span
                                                            key={`${item.productName}-${index}`}
                                                            className="flex items-center gap-2 text-sm text-kala-navy"
                                                        >
                                                            <span className="grid size-9 shrink-0 place-items-center overflow-hidden rounded bg-kala-page">
                                                                {item.thumbnailUrl ? (
                                                                    <img
                                                                        src={
                                                                            item.thumbnailUrl
                                                                        }
                                                                        alt=""
                                                                        loading="lazy"
                                                                        className="size-full object-cover"
                                                                    />
                                                                ) : (
                                                                    <ImageOff
                                                                        className="size-4 text-kala-muted"
                                                                        aria-hidden="true"
                                                                    />
                                                                )}
                                                            </span>
                                                            <span className="min-w-0 flex-1 truncate">
                                                                {
                                                                    item.productName
                                                                }
                                                            </span>
                                                            <span className="text-kala-muted">
                                                                ×{item.quantity}
                                                            </span>
                                                        </span>
                                                    ),
                                                )}
                                                <span className="flex justify-between text-xs text-kala-muted">
                                                    <span>
                                                        {formatNumber(
                                                            suborder.itemCount,
                                                        )}{' '}
                                                        sản phẩm
                                                    </span>
                                                    <span className="text-sm font-semibold text-kala-blue">
                                                        {formatPrice(
                                                            suborder.total,
                                                        )}
                                                    </span>
                                                </span>
                                            </span>
                                        ))}
                                    </Link>
                                </li>
                            ))}
                        </ul>
                    )}

                    {lastPage > 1 && (
                        <nav
                            aria-label="Phân trang"
                            className="flex items-center justify-center gap-3 text-sm"
                        >
                            {page > 1 && (
                                <Link
                                    href={href({ status, page: page - 1 })}
                                    className="flex items-center gap-1 rounded-full border border-kala-field-border bg-white px-3 py-1.5 hover:border-kala-blue"
                                >
                                    <ChevronLeft className="size-4" />
                                    Trước
                                </Link>
                            )}
                            <span className="text-kala-muted">
                                Trang {page}/{lastPage} · {formatNumber(total)}{' '}
                                đơn
                            </span>
                            {page < lastPage && (
                                <Link
                                    href={href({ status, page: page + 1 })}
                                    className="flex items-center gap-1 rounded-full border border-kala-field-border bg-white px-3 py-1.5 hover:border-kala-blue"
                                >
                                    Sau
                                    <ChevronRight className="size-4" />
                                </Link>
                            )}
                        </nav>
                    )}
                </section>
            </StorefrontShell>
        </>
    );
}
