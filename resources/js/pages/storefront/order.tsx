import { Head, router } from '@inertiajs/react';
import { CustomerOrdersShell } from '@/components/orders/customer-order-ui';
import { formatPrice } from '@/lib/storefront';
import OrderDetail from '@/pages/storefront/order-detail';
import type { OrderDetail as ParentOrder } from '@/types';

export default function Order({ order }: { order: ParentOrder }) {
    return (
        <>
            <Head title={`Đơn ${order.orderCode}`} />
            <CustomerOrdersShell
                title={`Chi tiết đơn ${order.orderCode}`}
                subtitle="Thông tin sản phẩm, thanh toán và hành trình đơn hàng của bạn."
                detail
            >
                <div className="flex flex-wrap items-center justify-between gap-3 rounded-xl border border-kala-field-border/70 bg-white p-5">
                    <p className="text-sm text-kala-muted">
                        {order.suborders.length} cửa hàng · Tổng thanh toán
                    </p>
                    <strong className="text-xl text-kala-blue">
                        {formatPrice(order.total)}
                    </strong>
                </div>
                {order.suborders.map((suborder) => (
                    <OrderDetail
                        key={suborder.id}
                        suborderId={suborder.id}
                        embedded
                        onChanged={() => router.reload({ only: ['order'] })}
                    />
                ))}
            </CustomerOrdersShell>
        </>
    );
}
