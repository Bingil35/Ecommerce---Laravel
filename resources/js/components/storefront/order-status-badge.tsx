import { cn } from '@/lib/utils';
import type { OrderStatus } from '@/types';

const styles: Record<OrderStatus, string> = {
    PENDING: 'bg-amber-100 text-amber-800',
    CONFIRMED: 'bg-sky-100 text-sky-800',
    SHIPPING: 'bg-indigo-100 text-indigo-800',
    DELIVERED: 'bg-emerald-100 text-emerald-800',
    CANCELLED: 'bg-slate-100 text-slate-600',
    RETURNED: 'bg-orange-100 text-orange-800',
};

export function OrderStatusBadge({
    status,
    label,
}: {
    status: OrderStatus;
    label: string;
}) {
    return (
        <span
            className={cn(
                'inline-flex shrink-0 items-center rounded-full px-2.5 py-0.5 text-xs font-medium',
                styles[status],
            )}
        >
            {label}
        </span>
    );
}

/** Nhãn trạng thái thanh toán của đơn tổng (orders.payment_status). */
export const PAYMENT_LABELS: Record<string, string> = {
    PENDING: 'Thanh toán khi nhận hàng',
    PAID: 'Đã thanh toán',
    CANCELLED: 'Đã hủy',
};

const dateFormat = new Intl.DateTimeFormat('vi-VN', {
    dateStyle: 'short',
    timeStyle: 'short',
});

export function formatDateTime(value: string | null): string {
    return value ? dateFormat.format(new Date(value)) : '';
}
