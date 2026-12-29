import { Head, Link } from '@inertiajs/react';
import { CircleCheck, MapPin, Store } from 'lucide-react';
import { StorefrontShell } from '@/components/storefront/storefront-shell';
import { formatPrice } from '@/lib/storefront';
import { products } from '@/routes';
import { orders as ordersPage } from '@/routes/account';
import { show as orderPage } from '@/routes/account/orders';
import type { OrderSummary } from '@/types';

export default function OrderPlaced({ order }: { order: OrderSummary }) {
    return (
        <>
            <Head title="Đặt hàng thành công" />
            <StorefrontShell>
                <section
                    aria-labelledby="placed-title"
                    className="mx-auto max-w-2xl space-y-5"
                >
                    <div className="flex flex-col items-center gap-2 rounded-xl bg-white px-6 py-8 text-center">
                        <CircleCheck
                            className="size-12 text-emerald-600"
                            aria-hidden="true"
                        />
                        <h1
                            id="placed-title"
                            className="text-2xl font-bold text-kala-navy"
                        >
                            Đặt hàng thành công
                        </h1>
                        <p className="text-sm text-kala-muted">
                            Đã tạo {order.suborders.length} đơn hàng · Thanh
                            toán khi nhận hàng · Tổng{' '}
                            <strong className="text-kala-blue">
                                {formatPrice(order.total)}
                            </strong>
                        </p>
                        <p className="text-sm text-kala-muted">
                            Các cửa hàng sẽ xác nhận đơn của bạn.
                        </p>
                    </div>

                    {order.address && (
                        <div className="flex gap-3 rounded-xl bg-white p-4 text-sm">
                            <MapPin
                                className="mt-0.5 size-4 shrink-0 text-kala-blue"
                                aria-hidden="true"
                            />
                            <p>
                                <span className="block font-medium text-kala-navy">
                                    {order.address.recipientName} ·{' '}
                                    {order.address.recipientPhone}
                                </span>
                                <span className="text-kala-muted">
                                    {order.address.line}
                                </span>
                            </p>
                        </div>
                    )}

                    {order.suborders.map((suborder) => (
                        <section
                            key={suborder.id}
                            aria-label={`Đơn của ${suborder.shopName}`}
                            className="overflow-hidden rounded-xl bg-white"
                        >
                            <header className="flex items-center justify-between gap-2 border-b border-kala-field-border/60 px-4 py-3">
                                <span className="flex items-center gap-2 font-semibold text-kala-navy">
                                    <Store
                                        className="size-4"
                                        aria-hidden="true"
                                    />
                                    {suborder.shopName}
                                </span>
                                <span className="rounded-full bg-amber-100 px-2.5 py-0.5 text-xs font-medium text-amber-800">
                                    Chờ xác nhận
                                </span>
                            </header>
                            <div className="flex flex-wrap items-center justify-between gap-2 px-4 py-3 text-sm">
                                <span>
                                    Mã đơn <strong>{suborder.orderCode}</strong>
                                </span>
                                <Link
                                    href={orderPage(suborder.id)}
                                    className="font-medium text-kala-blue hover:underline"
                                >
                                    Xem chi tiết đơn
                                </Link>
                            </div>
                            <ul className="divide-y divide-kala-field-border/60 text-sm">
                                {suborder.items.map((item, index) => (
                                    <li
                                        key={`${item.productName}-${index}`}
                                        className="flex justify-between gap-3 px-4 py-2"
                                    >
                                        <span className="text-kala-navy">
                                            {item.productName} × {item.quantity}
                                        </span>
                                        <span>{formatPrice(item.total)}</span>
                                    </li>
                                ))}
                            </ul>
                            <dl className="space-y-1 border-t border-kala-field-border/60 px-4 py-3 text-sm">
                                {Number(suborder.discountAmount) > 0 && (
                                    <div className="flex justify-between text-emerald-700">
                                        <dt>Giảm giá (voucher/Xu)</dt>
                                        <dd>
                                            −
                                            {formatPrice(
                                                suborder.discountAmount,
                                            )}
                                        </dd>
                                    </div>
                                )}
                                <div className="flex justify-between font-medium text-kala-navy">
                                    <dt>Tổng của shop</dt>
                                    <dd>{formatPrice(suborder.total)}</dd>
                                </div>
                            </dl>
                        </section>
                    ))}

                    <div className="flex flex-wrap justify-center gap-3">
                        <Link
                            href={ordersPage()}
                            className="inline-block rounded-full border border-kala-blue px-6 py-2.5 text-sm font-medium text-kala-blue hover:bg-kala-panel"
                        >
                            Đơn mua của tôi
                        </Link>
                        <Link
                            href={products()}
                            className="inline-block rounded-full bg-kala-blue px-6 py-2.5 text-sm font-medium text-white hover:bg-kala-blue-hover"
                        >
                            Tiếp tục mua sắm
                        </Link>
                    </div>
                </section>
            </StorefrontShell>
        </>
    );
}
