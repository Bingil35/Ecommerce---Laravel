import { Head, Link, router, useHttp } from '@inertiajs/react';
import {
    ArrowLeft,
    Check,
    Clock3,
    ImageOff,
    MapPin,
    Package,
    Truck,
} from 'lucide-react';
import { useState } from 'react';
import { toast } from 'sonner';
import { FormAlert } from '@/components/shop/form-alert';
import {
    formatDateTime,
    OrderStatusBadge,
} from '@/components/storefront/order-status-badge';
import { Button } from '@/components/ui/button';
import { apiErrorHandlers } from '@/lib/api-form';
import { formatPrice } from '@/lib/storefront';
import { update } from '@/routes/api/shop-owner/orders';
import { index } from '@/routes/shop-owner/orders';
import type { ApiResponse } from '@/types';
import type { ShopOrderDetail } from '@/types/shop-orders';

function OrderItemImage({ item }: { item: ShopOrderDetail['items'][number] }) {
    const [failed, setFailed] = useState<string[]>([]);
    const source = [item.variantImageUrl, item.productImageUrl].find(
        (url) => url && !failed.includes(url),
    );

    return (
        <div className="grid size-14 shrink-0 place-items-center overflow-hidden rounded-lg border bg-muted/40">
            {source ? (
                <img
                    src={source}
                    alt=""
                    loading="lazy"
                    className="size-full object-cover"
                    onError={() =>
                        setFailed((previous) => [...previous, source])
                    }
                />
            ) : (
                <ImageOff
                    className="size-5 text-muted-foreground"
                    role="img"
                    aria-label="Không có ảnh sản phẩm"
                />
            )}
        </div>
    );
}

export default function ShopOrder({
    shopName,
    order,
}: {
    shopName: string;
    order: ShopOrderDetail;
}) {
    const hasProductDiscount = Number(order.productDiscount) > 0;
    const form = useHttp<
        { status: ShopOrderDetail['nextStatus'] },
        ApiResponse<ShopOrderDetail>
    >({ status: null });
    const [error, setError] = useState<string | null>(null);
    const confirming = order.nextStatus === 'CONFIRMED';
    const ActionIcon = confirming ? Check : Truck;

    function changeStatus() {
        if (!order.nextStatus || form.processing) {
            return;
        }

        setError(null);
        form.transform(() => ({ status: order.nextStatus }));
        void form
            .submit(update(order.id), {
                onSuccess: ({ data, message }) => {
                    router.replaceProp('order', data);
                    toast.success(message);
                },
                onError: (errors) =>
                    setError(
                        errors.status ??
                            'Không thể cập nhật trạng thái đơn hàng.',
                    ),
                ...apiErrorHandlers(setError),
            })
            .catch(() => undefined);
    }

    return (
        <main className="mx-auto w-full max-w-7xl space-y-6 px-4 py-6 md:px-8 md:py-8">
            <Head title={`Chi tiết ${order.code}`} />
            <header className="space-y-3">
                <Link
                    href={index()}
                    className="inline-flex items-center gap-2 text-sm text-muted-foreground hover:text-foreground"
                >
                    <ArrowLeft className="size-4" aria-hidden="true" /> Đơn hàng
                    của shop
                </Link>
                <div className="flex flex-wrap items-center gap-3">
                    <h1 className="text-2xl font-semibold tracking-tight md:text-3xl">
                        {order.code}
                    </h1>
                    <OrderStatusBadge
                        status={order.status}
                        label={order.statusLabel}
                    />
                </div>
                <p className="text-sm text-muted-foreground">
                    {shopName} · {formatDateTime(order.createdAt)}
                </p>
            </header>

            <div className="grid items-start gap-5 lg:grid-cols-[minmax(0,1fr)_16rem] xl:grid-cols-[minmax(0,1fr)_20rem]">
                <div className="min-w-0 space-y-5">
                    <section
                        className="@container overflow-hidden rounded-xl border bg-card shadow-sm"
                        aria-labelledby="shop-order-items"
                    >
                        <h2
                            id="shop-order-items"
                            className="flex items-center gap-2 border-b px-5 py-4 font-semibold"
                        >
                            <Package
                                className="size-4 text-muted-foreground"
                                aria-hidden="true"
                            />{' '}
                            Sản phẩm trong đơn
                        </h2>
                        <ul className="divide-y">
                            {order.items.map((item) => (
                                <li
                                    key={item.id}
                                    className="grid grid-cols-[auto_minmax(0,1fr)] items-start gap-x-3 gap-y-1 px-4 py-4 text-sm @min-[28rem]:grid-cols-[auto_minmax(0,1fr)_auto] @min-[28rem]:px-5"
                                >
                                    <OrderItemImage item={item} />
                                    <div className="min-w-0 break-words">
                                        <p className="font-medium">
                                            {item.name}
                                        </p>
                                        {!item.optionsRecordedAtCheckout && (
                                            <p className="mt-1 text-xs text-muted-foreground">
                                                {item.options.length > 0
                                                    ? 'Phân loại hiện tại (không lưu lúc đặt)'
                                                    : 'Không lưu phân loại lúc đặt'}
                                            </p>
                                        )}
                                        {item.options.length > 0 && (
                                            <ul
                                                aria-label={
                                                    item.optionsRecordedAtCheckout
                                                        ? 'Phân loại lúc đặt'
                                                        : 'Phân loại hiện tại'
                                                }
                                                className="mt-1 flex flex-wrap gap-1.5"
                                            >
                                                {item.options.map(
                                                    ({ name, value }) => (
                                                        <li
                                                            key={name}
                                                            className="max-w-full min-w-0 rounded bg-muted px-1.5 py-0.5 text-xs [overflow-wrap:anywhere] text-muted-foreground"
                                                        >
                                                            {name.replaceAll(
                                                                ' ',
                                                                '\u00a0',
                                                            )}
                                                            :{' '}
                                                            {value.replaceAll(
                                                                ' ',
                                                                '\u00a0',
                                                            )}
                                                        </li>
                                                    ),
                                                )}
                                            </ul>
                                        )}
                                        <div className="mt-1 flex flex-wrap items-baseline gap-x-2 gap-y-0.5 tabular-nums">
                                            <span>
                                                {item.quantity} ×{' '}
                                                {formatPrice(item.price)}
                                            </span>
                                            {item.originalPrice !== null && (
                                                <del className="text-xs text-muted-foreground">
                                                    <span className="sr-only">
                                                        Giá gốc:{' '}
                                                    </span>
                                                    {formatPrice(
                                                        item.originalPrice,
                                                    )}
                                                </del>
                                            )}
                                        </div>
                                        {Number(item.productDiscount) > 0 && (
                                            <p className="text-xs font-medium text-emerald-700 dark:text-emerald-300">
                                                Giảm{' '}
                                                {formatPrice(
                                                    item.productDiscount,
                                                )}
                                            </p>
                                        )}
                                    </div>
                                    <span className="col-start-2 font-medium whitespace-nowrap tabular-nums @min-[28rem]:col-start-3">
                                        {formatPrice(item.subtotal)}
                                    </span>
                                </li>
                            ))}
                        </ul>
                        <dl className="space-y-2 border-t bg-muted/25 px-5 py-4 text-sm">
                            <div className="flex justify-between gap-3">
                                <dt>Tạm tính</dt>
                                <dd>{formatPrice(order.originalSubtotal)}</dd>
                            </div>
                            <div className="flex justify-between gap-3">
                                <dt>Phí vận chuyển</dt>
                                <dd>{formatPrice(order.shippingFee)}</dd>
                            </div>
                            {hasProductDiscount && (
                                <div className="flex justify-between gap-3">
                                    <dt>Giảm giá sản phẩm</dt>
                                    <dd>
                                        −{formatPrice(order.productDiscount)}
                                    </dd>
                                </div>
                            )}
                            <div className="flex justify-between gap-3">
                                <dt>Giảm từ voucher</dt>
                                <dd>
                                    {Number(order.discount) > 0 ? '−' : ''}
                                    {formatPrice(order.discount)}
                                </dd>
                            </div>
                            <div className="mt-3 flex justify-between gap-3 border-t pt-3 font-semibold">
                                <dt>Tổng tiền của shop</dt>
                                <dd>{formatPrice(order.total)}</dd>
                            </div>
                        </dl>
                    </section>

                    <section
                        className="rounded-xl border bg-card p-5 shadow-sm"
                        aria-labelledby="shop-order-history"
                    >
                        <h2
                            id="shop-order-history"
                            className="mb-4 flex items-center gap-2 font-semibold"
                        >
                            <Clock3
                                className="size-4 text-muted-foreground"
                                aria-hidden="true"
                            />{' '}
                            Lịch sử trạng thái
                        </h2>
                        {order.history.length === 0 ? (
                            <p className="text-sm text-muted-foreground">
                                Chưa có lịch sử trạng thái.
                            </p>
                        ) : (
                            <ol className="ml-1.5 border-l">
                                {order.history.map((entry) => (
                                    <li
                                        key={entry.id}
                                        className="relative space-y-1 pb-5 pl-5 text-sm last:pb-0"
                                    >
                                        <span
                                            aria-hidden="true"
                                            className="absolute top-1.5 -left-1 size-2 rounded-full bg-blue-600"
                                        />
                                        <div className="flex flex-wrap items-baseline justify-between gap-x-4">
                                            <span className="font-medium">
                                                {entry.oldStatus && (
                                                    <span className="text-muted-foreground">
                                                        {entry.oldStatus} →{' '}
                                                    </span>
                                                )}
                                                {entry.newStatusLabel}
                                            </span>
                                            <span className="text-xs text-muted-foreground">
                                                {formatDateTime(
                                                    entry.createdAt,
                                                )}
                                            </span>
                                        </div>
                                        <p className="text-muted-foreground">
                                            {entry.actor}
                                            {entry.note && <> · {entry.note}</>}
                                        </p>
                                    </li>
                                ))}
                            </ol>
                        )}
                    </section>
                </div>

                <aside className="space-y-5">
                    <section
                        className="rounded-xl border border-blue-200 bg-blue-50 p-5 dark:border-blue-900 dark:bg-blue-950/40"
                        aria-labelledby="shop-order-action"
                    >
                        <h2 id="shop-order-action" className="font-semibold">
                            Xử lý đơn
                        </h2>
                        <p className="my-3 text-sm text-muted-foreground">
                            {confirming
                                ? 'Xác nhận để bắt đầu chuẩn bị hàng cho khách.'
                                : order.nextStatus === 'SHIPPING'
                                  ? 'Chỉ cập nhật sau khi đã bàn giao hàng cho đơn vị vận chuyển.'
                                  : order.status === 'SHIPPING'
                                    ? 'Đang chờ khách xác nhận đã nhận hàng.'
                                    : 'Đơn này không còn thao tác nào.'}
                        </p>
                        <FormAlert message={error} />
                        {order.nextStatus && (
                            <Button
                                className="w-full bg-blue-700 text-white hover:bg-blue-800"
                                disabled={form.processing}
                                onClick={changeStatus}
                            >
                                <ActionIcon aria-hidden="true" />
                                {form.processing
                                    ? 'Đang cập nhật…'
                                    : confirming
                                      ? 'Xác nhận đơn'
                                      : 'Bàn giao vận chuyển'}
                            </Button>
                        )}
                        {error && (
                            <Button
                                variant="outline"
                                className="mt-2 w-full"
                                onClick={() => {
                                    setError(null);
                                    router.reload();
                                }}
                            >
                                Tải lại đơn
                            </Button>
                        )}
                    </section>

                    <section
                        className="rounded-xl border bg-card p-5 shadow-sm"
                        aria-labelledby="shop-order-recipient"
                    >
                        <h2
                            id="shop-order-recipient"
                            className="mb-3 flex items-center gap-2 font-semibold"
                        >
                            <MapPin
                                className="size-4 text-muted-foreground"
                                aria-hidden="true"
                            />{' '}
                            Người nhận
                        </h2>
                        <div className="space-y-1 text-sm">
                            <p className="font-medium">
                                {order.recipient ?? 'Không có tên người nhận'}
                            </p>
                            {order.phone && <p>{order.phone}</p>}
                            {order.address && (
                                <p className="text-muted-foreground">
                                    {order.address}
                                </p>
                            )}
                            {order.paymentMethod === 'COD' && (
                                <p className="border-t pt-3 text-muted-foreground">
                                    Thanh toán khi nhận hàng (COD)
                                </p>
                            )}
                        </div>
                    </section>
                </aside>
            </div>
        </main>
    );
}
