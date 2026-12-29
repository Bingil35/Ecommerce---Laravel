import { Head, Link, router } from '@inertiajs/react';
import { ArrowRight, PackageSearch, Store, Truck } from 'lucide-react';
import { useState } from 'react';
import { Pager } from '@/components/commerce';
import type { Page } from '@/components/commerce';
import {
    CancelOrderButton,
    ConfirmReceiptButton,
    CustomerOrdersShell,
    orderDate,
    OrderProductRow,
    OrderStatusBadge,
    primaryOrderButton,
    statusLabels,
} from '@/components/orders/customer-order-ui';
import { formatPrice } from '@/lib/storefront';
import { cn } from '@/lib/utils';
import type { CustomerOrder, OrderStatus } from '@/types/order';

type Update = {
    id: string;
    title: string;
    content: string;
    orderId?: string;
    product?: { slug: string | null };
};
export default function Orders({
    orders,
    status: initialStatus = '',
    updates = [],
    reviewUpdates = [],
}: {
    orders: Page<CustomerOrder>;
    status?: OrderStatus | 'DELIVERED' | null | '';
    updates?: Update[];
    reviewUpdates?: Update[];
}) {
    const status =
        initialStatus === 'DELIVERED' ? 'COMPLETED' : (initialStatus ?? '');
    const [loading, setLoading] = useState(false);
    const visit = (nextStatus: OrderStatus | '', page = 1) => {
        router.get(
            '/account/orders',
            {
                ...(nextStatus
                    ? {
                          status:
                              nextStatus === 'COMPLETED'
                                  ? 'DELIVERED'
                                  : nextStatus,
                      }
                    : {}),
                ...(page > 1 ? { page } : {}),
            },
            {
                only: ['orders', 'status'],
                preserveState: true,
                preserveScroll: true,
                replace: true,
                onStart: () => setLoading(true),
                onFinish: () => setLoading(false),
            },
        );
    };
    const load = () =>
        new Promise<void>((resolve) => {
            router.reload({
                only: ['orders', 'updates', 'reviewUpdates'],
                onFinish: () => resolve(),
            });
        });
    return (
        <>
            <Head title="Đơn mua của tôi" />
            <CustomerOrdersShell
                title="Đơn mua của tôi"
                subtitle="Theo dõi hành trình và xem lại những đơn hàng bạn đã mua."
            >
                {updates.length + reviewUpdates.length > 0 && (
                    <details className="rounded-xl border border-kala-field-border/70 bg-white p-4">
                        <summary className="cursor-pointer text-sm font-semibold">
                            Thông báo đơn hàng và phản hồi (
                            {updates.length + reviewUpdates.length})
                        </summary>
                        <ul className="mt-3 divide-y divide-kala-field-border/50">
                            {[...updates, ...reviewUpdates].map((update) => (
                                <li key={update.id} className="py-3 text-sm">
                                    <p className="font-medium">
                                        {update.title}
                                    </p>
                                    <p className="mt-1 text-kala-muted">
                                        {update.content}
                                    </p>
                                    {update.orderId ? (
                                        <Link
                                            href={`/account/orders/${update.orderId}`}
                                            className="mt-1 inline-block text-xs text-kala-blue"
                                        >
                                            Xem đơn hàng
                                        </Link>
                                    ) : update.product?.slug ? (
                                        <Link
                                            href={`/products/${encodeURIComponent(update.product.slug)}`}
                                            className="mt-1 inline-block text-xs text-kala-blue"
                                        >
                                            Xem phản hồi
                                        </Link>
                                    ) : null}
                                </li>
                            ))}
                        </ul>
                    </details>
                )}
                <nav
                    aria-label="Lọc trạng thái đơn hàng"
                    className="flex overflow-x-auto rounded-xl border border-kala-field-border/60 bg-white p-1 shadow-sm"
                >
                    {[
                        { value: '', label: 'Tất cả' },
                        ...Object.entries(statusLabels).map(
                            ([value, label]) => ({
                                value: value as OrderStatus,
                                label,
                            }),
                        ),
                    ].map((tab) => (
                        <button
                            key={tab.value}
                            type="button"
                            aria-pressed={status === tab.value}
                            disabled={loading}
                            onClick={() => visit(tab.value as OrderStatus | '')}
                            className={cn(
                                'shrink-0 rounded-lg px-4 py-3 text-sm font-medium whitespace-nowrap transition focus-visible:outline-2 focus-visible:outline-kala-blue',
                                status === tab.value
                                    ? 'bg-kala-blue text-white'
                                    : 'text-kala-muted hover:bg-kala-page hover:text-kala-blue',
                            )}
                        >
                            {tab.label}
                        </button>
                    ))}
                </nav>
                <div
                    aria-busy={loading}
                    className={loading ? 'opacity-60' : undefined}
                >
                    <OrderResults
                        data={orders}
                        status={status}
                        load={load}
                        onPage={(page) => visit(status, page)}
                    />
                </div>
            </CustomerOrdersShell>
        </>
    );
}

function OrderResults({
    data,
    load,
    status,
    onPage,
}: {
    data: Page<CustomerOrder>;
    load: () => Promise<void>;
    status: OrderStatus | '';
    onPage: (page: number) => void;
}) {
    if (data.data.length === 0)
        return (
            <div className="rounded-2xl border border-dashed border-kala-field-border bg-white px-5 py-16 text-center">
                <PackageSearch
                    className="mx-auto mb-4 size-14 text-kala-blue/50"
                    aria-hidden
                />
                <h2 className="text-lg font-semibold">
                    {status
                        ? 'Chưa có đơn ở trạng thái này'
                        : 'Bạn chưa có đơn hàng nào'}
                </h2>
                <p className="mt-2 mb-5 text-sm text-kala-muted">
                    Các đơn hàng của bạn sẽ xuất hiện tại đây sau khi đặt mua.
                </p>
                <Link href="/products" className={primaryOrderButton}>
                    Khám phá sản phẩm
                </Link>
            </div>
        );
    return (
        <div className="space-y-4">
            {data.data.map((order) => (
                <article
                    key={order.id}
                    className="overflow-hidden rounded-xl border border-kala-field-border/70 bg-white shadow-sm"
                >
                    <header className="flex flex-wrap items-center justify-between gap-3 border-b border-kala-field-border/50 px-4 py-3 sm:px-5">
                        <div className="flex items-center gap-2 text-sm font-semibold">
                            <Store
                                className="size-4 text-kala-blue"
                                aria-hidden
                            />
                            {order.shop_name}
                        </div>
                        <OrderStatusBadge status={order.status} />
                    </header>
                    <div className="px-4 sm:px-5">
                        <div className="flex flex-wrap items-center justify-between gap-2 pt-3 text-xs text-kala-muted">
                            <span>
                                Đơn{' '}
                                <Link
                                    href={`/account/orders/${order.order_id}#shop-${order.id}`}
                                    className="font-medium text-kala-navy hover:text-kala-blue"
                                >
                                    {order.order_code}
                                </Link>
                            </span>
                            <time dateTime={order.created_at}>
                                {orderDate(order.created_at)}
                            </time>
                        </div>
                        <div className="divide-y divide-kala-field-border/40">
                            {order.lines.slice(0, 2).map((line) => (
                                <OrderProductRow key={line.id} line={line} />
                            ))}
                        </div>
                        {order.lines.length > 2 && (
                            <Link
                                href={`/account/orders/${order.order_id}#shop-${order.id}`}
                                className="mb-4 block text-xs text-kala-blue"
                            >
                                Xem thêm {order.lines.length - 2} sản phẩm trong
                                đơn
                            </Link>
                        )}
                    </div>
                    <footer className="flex flex-wrap items-center justify-between gap-4 border-t border-kala-field-border/50 bg-kala-page/60 px-4 py-4 sm:px-5">
                        <div>
                            <p className="text-xs text-kala-muted">
                                {order.lines.reduce(
                                    (total, line) => total + line.quantity,
                                    0,
                                )}{' '}
                                sản phẩm · Thanh toán khi nhận hàng
                            </p>
                            <p className="mt-1 text-sm">
                                Tổng tiền{' '}
                                <strong className="ml-2 text-lg text-kala-blue">
                                    {formatPrice(order.total)}
                                </strong>
                            </p>
                        </div>
                        <div className="flex flex-wrap gap-2">
                            {order.status === 'SHIPPING' && (
                                <ConfirmReceiptButton
                                    id={order.id}
                                    onConfirmed={load}
                                />
                            )}
                            {order.status === 'PENDING' && (
                                <CancelOrderButton
                                    id={order.id}
                                    code={order.order_code}
                                    onCancelled={load}
                                />
                            )}
                            <Link
                                href={`/account/orders/${order.order_id}#shop-${order.id}`}
                                className={primaryOrderButton}
                            >
                                {order.status === 'COMPLETED' &&
                                order.lines.some(
                                    (line) =>
                                        !order.reviews.some(
                                            (review) =>
                                                review.product_id ===
                                                line.product_id,
                                        ),
                                )
                                    ? 'Xem chi tiết & đánh giá'
                                    : 'Xem chi tiết'}
                                <ArrowRight className="size-4" aria-hidden />
                            </Link>
                        </div>
                    </footer>
                    {order.status === 'SHIPPING' && (
                        <p className="flex items-center gap-2 border-t border-kala-field-border/50 px-5 py-2.5 text-xs text-sky-700">
                            <Truck className="size-4" aria-hidden />
                            Đơn hàng đang được giao đến bạn.
                        </p>
                    )}
                </article>
            ))}
            {data.last_page > 1 && (
                <Pager
                    page={data.current_page}
                    last={data.last_page}
                    onPage={onPage}
                />
            )}
        </div>
    );
}
