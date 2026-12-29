import { Head, Link } from '@inertiajs/react';
import {
    Check,
    CheckCircle2,
    Clock3,
    CreditCard,
    Gift,
    MapPin,
    Package,
    Store,
    Truck,
} from 'lucide-react';
import { useCommerce } from '@/components/commerce';
import {
    CancelOrderButton,
    ConfirmReceiptButton,
    CustomerOrdersShell,
    orderButton,
    orderCode,
    orderDate,
    OrderProductRow,
    OrderStatusBadge,
    statusLabels,
} from '@/components/orders/customer-order-ui';
import { ProductReview } from '@/components/orders/order-review';
import { formatPrice } from '@/lib/storefront';
import { cn } from '@/lib/utils';
import type { CustomerOrderDetail, OrderStatus } from '@/types/order';

const messages: Record<OrderStatus, string> = {
    PENDING:
        'Shop đang tiếp nhận đơn hàng. Bạn vẫn có thể hủy trước khi đơn được xác nhận.',
    CONFIRMED: 'Shop đã xác nhận và đang chuẩn bị sản phẩm cho bạn.',
    SHIPPING: 'Đơn hàng đang được giao đến địa chỉ nhận hàng của bạn.',
    COMPLETED: 'Đơn hàng đã hoàn tất. Cảm ơn bạn đã mua sắm tại Kala!',
    CANCELLED:
        'Đơn hàng đã được hủy. Xem thông tin ưu đãi đã hoàn ở phần thanh toán.',
    RETURNED:
        'Shop đã xác nhận nhận lại toàn bộ hàng. Các ưu đãi được xử lý theo quy tắc hoàn đơn.',
};

export default function OrderDetail({ suborderId }: { suborderId: string }) {
    const {
        data: order,
        error,
        load,
    } = useCommerce<CustomerOrderDetail>(
        `/api/customer/purchases/${suborderId}`,
    );
    return (
        <>
            <Head title={`Đơn #${orderCode(suborderId)}`} />
            <CustomerOrdersShell
                title={`Chi tiết đơn #${orderCode(suborderId)}`}
                subtitle="Thông tin sản phẩm, thanh toán và hành trình đơn hàng của bạn."
                detail
            >
                {error ? (
                    <div
                        role="alert"
                        className="rounded-xl border border-rose-200 bg-rose-50 p-5 text-sm text-rose-700"
                    >
                        {error}
                        <button
                            className={cn(orderButton, 'ml-3')}
                            onClick={() => void load()}
                        >
                            Thử lại
                        </button>
                    </div>
                ) : !order ? (
                    <div
                        role="status"
                        aria-label="Đang tải chi tiết đơn hàng"
                        className="h-96 animate-pulse rounded-xl bg-white"
                    />
                ) : (
                    <>
                        <section
                            className={cn(
                                'rounded-xl border p-5',
                                order.status === 'CANCELLED' ||
                                    order.status === 'RETURNED'
                                    ? 'border-slate-200 bg-slate-50'
                                    : 'border-kala-blue/15 bg-kala-panel',
                            )}
                        >
                            <div className="flex flex-wrap items-center justify-between gap-4">
                                <div className="flex items-start gap-3">
                                    <div className="rounded-full bg-white p-3 text-kala-blue">
                                        {order.status === 'SHIPPING' ? (
                                            <Truck
                                                className="size-6"
                                                aria-hidden
                                            />
                                        ) : order.status === 'COMPLETED' ? (
                                            <CheckCircle2
                                                className="size-6"
                                                aria-hidden
                                            />
                                        ) : (
                                            <Package
                                                className="size-6"
                                                aria-hidden
                                            />
                                        )}
                                    </div>
                                    <div>
                                        <OrderStatusBadge
                                            status={order.status}
                                        />
                                        <p className="mt-2 max-w-xl text-sm leading-6">
                                            {messages[order.status]}
                                        </p>
                                    </div>
                                </div>
                                {order.status === 'SHIPPING' && (
                                    <ConfirmReceiptButton
                                        id={order.id}
                                        onConfirmed={load}
                                    />
                                )}
                                {order.status === 'PENDING' && (
                                    <CancelOrderButton
                                        id={order.id}
                                        onCancelled={load}
                                    />
                                )}
                            </div>
                            <p className="mt-4 text-xs text-kala-muted">
                                Đặt lúc{' '}
                                <time dateTime={order.created_at}>
                                    {orderDate(order.created_at)}
                                </time>{' '}
                                · Mã đơn:{' '}
                                <span className="font-mono break-all">
                                    {order.id}
                                </span>
                            </p>
                        </section>
                        <div className="grid items-start gap-5 lg:grid-cols-3">
                            <div className="space-y-5 lg:col-span-2">
                                <section className="rounded-xl border border-kala-field-border/70 bg-white p-5">
                                    <h2 className="flex items-center gap-2 font-semibold">
                                        <Store
                                            className="size-4 text-kala-blue"
                                            aria-hidden
                                        />
                                        {order.shop_name}
                                    </h2>
                                    <div className="mt-2 divide-y divide-kala-field-border/50">
                                        {order.lines.map((line) => (
                                            <OrderProductRow
                                                key={line.id}
                                                line={line}
                                            />
                                        ))}
                                    </div>
                                </section>
                                <section className="rounded-xl border border-kala-field-border/70 bg-white p-5">
                                    <h2 className="mb-5 flex items-center gap-2 font-semibold">
                                        <Clock3
                                            className="size-4 text-kala-blue"
                                            aria-hidden
                                        />
                                        Lịch sử đơn hàng
                                    </h2>
                                    <ol className="space-y-0">
                                        {order.history.map((event, index) => (
                                            <li
                                                key={`${event.to_status}-${index}`}
                                                className="relative flex gap-3 pb-6 last:pb-0"
                                            >
                                                {index <
                                                    order.history.length -
                                                        1 && (
                                                    <span
                                                        className="absolute top-6 left-3 h-[calc(100%-1.5rem)] w-px bg-kala-field-border"
                                                        aria-hidden
                                                    />
                                                )}
                                                <span
                                                    className={cn(
                                                        'z-10 flex size-6 shrink-0 items-center justify-center rounded-full',
                                                        index ===
                                                            order.history
                                                                .length -
                                                                1
                                                            ? 'bg-kala-blue text-white'
                                                            : 'bg-kala-panel text-kala-blue',
                                                    )}
                                                >
                                                    <Check
                                                        className="size-3.5"
                                                        aria-hidden
                                                    />
                                                </span>
                                                <div>
                                                    <p className="text-sm font-medium">
                                                        {
                                                            statusLabels[
                                                                event.to_status
                                                            ]
                                                        }
                                                    </p>
                                                    {event.created_at && (
                                                        <time
                                                            dateTime={
                                                                event.created_at
                                                            }
                                                            className="mt-1 block text-xs text-kala-muted"
                                                        >
                                                            {orderDate(
                                                                event.created_at,
                                                            )}
                                                        </time>
                                                    )}
                                                </div>
                                            </li>
                                        ))}
                                    </ol>
                                </section>
                                {order.status === 'COMPLETED' && (
                                    <section className="space-y-4 rounded-xl border border-kala-field-border/70 bg-white p-5">
                                        <div>
                                            <h2 className="font-semibold">
                                                Đánh giá sản phẩm
                                            </h2>
                                            <p className="mt-1 text-xs leading-5 text-kala-muted">
                                                Chia sẻ trải nghiệm sau mua.
                                                Đánh giá được duyệt sẽ nhận Kala
                                                Xu theo chính sách.
                                            </p>
                                        </div>
                                        {[
                                            ...new Map(
                                                order.lines.map((line) => [
                                                    line.product_id,
                                                    line,
                                                ]),
                                            ).values(),
                                        ].map((line) => (
                                            <ProductReview
                                                key={line.product_id}
                                                suborder={order.id}
                                                product={line.product_id}
                                                name={line.product_name}
                                                review={order.reviews.find(
                                                    (review) =>
                                                        review.product_id ===
                                                        line.product_id,
                                                )}
                                                onSaved={load}
                                            />
                                        ))}
                                    </section>
                                )}
                            </div>
                            <aside className="space-y-5">
                                <section className="rounded-xl border border-kala-field-border/70 bg-white p-5">
                                    <h2 className="mb-4 flex items-center gap-2 font-semibold">
                                        <MapPin
                                            className="size-4 text-kala-blue"
                                            aria-hidden
                                        />
                                        Địa chỉ nhận hàng
                                    </h2>
                                    <p className="text-sm font-semibold">
                                        {order.address.recipient_name}
                                    </p>
                                    <p className="mt-1 text-sm text-kala-muted">
                                        {order.address.recipient_phone}
                                    </p>
                                    <p className="mt-2 text-sm leading-6 text-kala-muted">
                                        {order.address.address_detail},{' '}
                                        {order.address.ward},{' '}
                                        {order.address.province_city}
                                    </p>
                                </section>
                                <section className="rounded-xl border border-kala-field-border/70 bg-white p-5">
                                    <h2 className="mb-4 flex items-center gap-2 font-semibold">
                                        <CreditCard
                                            className="size-4 text-kala-blue"
                                            aria-hidden
                                        />
                                        Thông tin thanh toán
                                    </h2>
                                    <dl className="space-y-3 text-sm">
                                        <div className="flex justify-between gap-2">
                                            <dt className="text-kala-muted">
                                                Tiền hàng
                                            </dt>
                                            <dd>
                                                {formatPrice(order.subtotal)}
                                            </dd>
                                        </div>
                                        <div className="flex justify-between gap-2">
                                            <dt className="text-kala-muted">
                                                Phí vận chuyển
                                            </dt>
                                            <dd>
                                                {formatPrice(
                                                    order.shipping_fee,
                                                )}
                                            </dd>
                                        </div>
                                        {Number(order.coupon_discount) > 0 && (
                                            <div className="flex justify-between gap-2">
                                                <dt className="text-kala-muted">
                                                    Voucher của shop
                                                </dt>
                                                <dd className="text-emerald-700">
                                                    −
                                                    {formatPrice(
                                                        order.coupon_discount,
                                                    )}
                                                </dd>
                                            </div>
                                        )}
                                        {order.points_used > 0 && (
                                            <div className="flex justify-between gap-2">
                                                <dt className="text-kala-muted">
                                                    Kala Xu ({order.points_used}{' '}
                                                    Xu)
                                                </dt>
                                                <dd className="text-emerald-700">
                                                    −
                                                    {formatPrice(
                                                        order.points_discount,
                                                    )}
                                                </dd>
                                            </div>
                                        )}
                                        <div className="flex items-center justify-between gap-2 border-t border-kala-field-border/70 pt-4">
                                            <dt className="font-semibold">
                                                Tổng tiền đơn
                                            </dt>
                                            <dd className="text-xl font-bold text-kala-blue">
                                                {formatPrice(order.total)}
                                            </dd>
                                        </div>
                                    </dl>
                                    <p className="mt-4 rounded-lg bg-kala-page p-3 text-xs leading-5 text-kala-muted">
                                        Thanh toán khi nhận hàng (COD)
                                    </p>
                                    {order.points_refunded && (
                                        <p className="mt-3 flex items-start gap-2 text-xs leading-5 text-emerald-700">
                                            <Gift
                                                className="mt-0.5 size-4 shrink-0"
                                                aria-hidden
                                            />
                                            Đã hoàn {order.points_used} Kala Xu
                                            đã dùng cho đơn này.
                                        </p>
                                    )}
                                </section>
                                <Link
                                    href="/orders"
                                    className={cn(orderButton, 'w-full')}
                                >
                                    Quay lại danh sách đơn mua
                                </Link>
                            </aside>
                        </div>
                    </>
                )}
            </CustomerOrdersShell>
        </>
    );
}
