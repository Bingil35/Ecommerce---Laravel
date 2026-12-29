import { Link } from '@inertiajs/react';
import { ChevronRight, Package, ShoppingBag, X } from 'lucide-react';
import { useState } from 'react';
import type { ReactNode } from 'react';
import { StorefrontShell } from '@/components/storefront/storefront-shell';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
    DialogTrigger,
} from '@/components/ui/dialog';
import { cartRequest, errorMessage } from '@/lib/cart-api';
import { formatPrice } from '@/lib/storefront';
import { cn } from '@/lib/utils';
import type { OrderLine, OrderStatus } from '@/types/order';

export const statusLabels: Record<OrderStatus, string> = {
    PENDING: 'Chờ xác nhận',
    CONFIRMED: 'Đã xác nhận',
    SHIPPING: 'Đang giao',
    COMPLETED: 'Hoàn tất',
    CANCELLED: 'Đã hủy',
    RETURNED: 'Đã hoàn trả',
};
const tones: Record<OrderStatus, string> = {
    PENDING: 'bg-amber-50 text-amber-800',
    CONFIRMED: 'bg-blue-50 text-blue-700',
    SHIPPING: 'bg-sky-50 text-sky-700',
    COMPLETED: 'bg-emerald-50 text-emerald-700',
    CANCELLED: 'bg-slate-100 text-slate-600',
    RETURNED: 'bg-orange-50 text-orange-700',
};
export const orderButton =
    'inline-flex items-center justify-center gap-2 rounded-lg border border-kala-field-border bg-white px-4 py-2 text-sm font-medium text-kala-navy transition hover:border-kala-blue hover:text-kala-blue focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-kala-blue disabled:opacity-50';
export const primaryOrderButton = cn(
    orderButton,
    'border-kala-blue bg-kala-blue text-white hover:bg-kala-blue-hover hover:text-white',
);

export function orderDate(value: string) {
    return new Intl.DateTimeFormat('vi-VN', {
        dateStyle: 'short',
        timeStyle: 'short',
        timeZone: 'Asia/Ho_Chi_Minh',
    }).format(new Date(value));
}

export function OrderStatusBadge({ status }: { status: OrderStatus }) {
    return (
        <span
            className={cn(
                'inline-flex items-center gap-1.5 rounded-full px-3 py-1 text-xs font-semibold whitespace-nowrap',
                tones[status],
            )}
        >
            <span className="size-1.5 rounded-full bg-current" />
            {statusLabels[status]}
        </span>
    );
}

export function CustomerOrdersShell({
    title,
    subtitle,
    detail = false,
    children,
}: {
    title: string;
    subtitle: string;
    detail?: boolean;
    children: ReactNode;
}) {
    return (
        <StorefrontShell>
            <div className="space-y-6">
                <nav
                    aria-label="Đường dẫn"
                    className="flex items-center gap-2 text-xs text-kala-muted"
                >
                    <Link href="/" className="hover:text-kala-blue">
                        Trang chủ
                    </Link>
                    <ChevronRight className="size-3" aria-hidden />
                    {detail ? (
                        <>
                            <Link
                                href="/account/orders"
                                className="hover:text-kala-blue"
                            >
                                Đơn mua của tôi
                            </Link>
                            <ChevronRight className="size-3" aria-hidden />
                            <span>Chi tiết đơn hàng</span>
                        </>
                    ) : (
                        <span>Đơn mua của tôi</span>
                    )}
                </nav>
                <header className="flex flex-wrap items-center justify-between gap-4">
                    <div>
                        <h1 className="text-2xl font-bold tracking-tight">
                            {title}
                        </h1>
                        <p className="mt-1 text-sm text-kala-muted">
                            {subtitle}
                        </p>
                    </div>
                    <Link
                        href={detail ? '/account/orders' : '/products'}
                        className={orderButton}
                    >
                        <ShoppingBag className="size-4" aria-hidden />
                        {detail ? 'Tất cả đơn mua' : 'Tiếp tục mua sắm'}
                    </Link>
                </header>
                {children}
            </div>
        </StorefrontShell>
    );
}

export function OrderProductRow({ line }: { line: OrderLine }) {
    const [failed, setFailed] = useState(false);
    return (
        <div className="flex gap-3 py-4 sm:gap-4">
            <div className="flex size-20 shrink-0 items-center justify-center overflow-hidden rounded-lg border border-kala-field-border/60 bg-kala-page">
                {line.thumbnail_url && !failed ? (
                    <img
                        src={line.thumbnail_url}
                        alt={line.product_name}
                        className="size-full object-cover"
                        loading="lazy"
                        onError={() => setFailed(true)}
                    />
                ) : (
                    <Package
                        className="size-8 text-kala-muted/50"
                        aria-hidden
                    />
                )}
            </div>
            <div className="min-w-0 flex-1">
                <h3 className="line-clamp-2 text-sm leading-5 font-medium">
                    {line.product_slug ? (
                        <Link
                            href={`/products/${encodeURIComponent(line.product_slug)}`}
                            className="hover:text-kala-blue"
                        >
                            {line.product_name}
                        </Link>
                    ) : (
                        line.product_name
                    )}
                </h3>
                <p className="mt-1 text-xs break-all text-kala-muted">
                    SKU: {line.sku}
                </p>
                <div className="mt-2 flex flex-wrap items-center justify-between gap-2 text-sm">
                    <span className="text-kala-muted">
                        Số lượng: {line.quantity}
                    </span>
                    <span className="flex flex-wrap items-baseline gap-2">
                        {line.original_price &&
                            Number(line.original_price) >
                                Number(line.unit_price) && (
                                <del className="text-xs text-kala-muted">
                                    {formatPrice(line.original_price)}
                                </del>
                            )}
                        <span>{formatPrice(line.unit_price)}</span>
                    </span>
                </div>
            </div>
            <strong className="hidden shrink-0 self-center text-sm sm:block">
                {formatPrice(line.line_total)}
            </strong>
        </div>
    );
}

export function CancelOrderButton({
    id,
    code,
    onCancelled,
}: {
    id: string;
    code: string;
    onCancelled: () => Promise<void>;
}) {
    const [open, setOpen] = useState(false);
    const [busy, setBusy] = useState(false);
    const [error, setError] = useState('');
    const [reason, setReason] = useState('');
    return (
        <Dialog
            open={open}
            onOpenChange={(value) => {
                if (!busy) {
                    setOpen(value);
                    setError('');
                }
            }}
        >
            <DialogTrigger asChild>
                <button type="button" className={orderButton}>
                    <X className="size-4" aria-hidden />
                    Hủy đơn
                </button>
            </DialogTrigger>
            <DialogContent className="bg-white text-kala-navy">
                <DialogHeader>
                    <DialogTitle>Hủy đơn {code}?</DialogTitle>
                    <DialogDescription>
                        Đơn chỉ có thể hủy khi đang chờ xác nhận. Kala Xu và
                        lượt ưu đãi đã dùng sẽ được hoàn theo quy tắc của đơn.
                    </DialogDescription>
                </DialogHeader>
                <label className="space-y-2 text-sm">
                    <span>Lý do hủy đơn</span>
                    <textarea
                        value={reason}
                        onChange={(event) => setReason(event.target.value)}
                        minLength={5}
                        maxLength={500}
                        rows={3}
                        disabled={busy}
                        placeholder="Cho shop biết lý do bạn muốn hủy đơn…"
                        className="w-full rounded-lg border border-kala-field-border p-3"
                    />
                </label>
                {error && (
                    <p role="alert" className="text-sm text-rose-700">
                        {error}
                    </p>
                )}
                <DialogFooter>
                    <button
                        type="button"
                        className={orderButton}
                        disabled={busy}
                        onClick={() => setOpen(false)}
                    >
                        Giữ lại đơn
                    </button>
                    <button
                        type="button"
                        disabled={busy || reason.trim().length < 5}
                        className={cn(
                            primaryOrderButton,
                            'border-rose-600 bg-rose-600 hover:bg-rose-700',
                        )}
                        onClick={async () => {
                            setBusy(true);
                            setError('');
                            try {
                                await cartRequest(
                                    `/api/customer/orders/sub-orders/${id}/cancel`,
                                    'POST',
                                    { reason: reason.trim() },
                                );
                                await onCancelled();
                                setOpen(false);
                            } catch (caught) {
                                setError(errorMessage(caught));
                            } finally {
                                setBusy(false);
                            }
                        }}
                    >
                        {busy ? 'Đang hủy…' : 'Xác nhận hủy đơn'}
                    </button>
                </DialogFooter>
            </DialogContent>
        </Dialog>
    );
}

export function ConfirmReceiptButton({
    id,
    onConfirmed,
}: {
    id: string;
    onConfirmed: () => Promise<void>;
}) {
    const [open, setOpen] = useState(false);
    const [busy, setBusy] = useState(false);
    const [error, setError] = useState('');
    return (
        <Dialog
            open={open}
            onOpenChange={(value) => {
                if (!busy) {
                    setOpen(value);
                    setError('');
                }
            }}
        >
            <DialogTrigger asChild>
                <button type="button" className={primaryOrderButton}>
                    Đã nhận hàng
                </button>
            </DialogTrigger>
            <DialogContent className="bg-white text-kala-navy">
                <DialogHeader>
                    <DialogTitle>Xác nhận đã nhận hàng?</DialogTitle>
                    <DialogDescription>
                        Chỉ xác nhận khi bạn đã nhận đủ sản phẩm. Đơn sẽ hoàn
                        tất và Kala Xu mua hàng được tính theo số tiền thực trả.
                    </DialogDescription>
                </DialogHeader>
                {error && (
                    <p role="alert" className="text-sm text-rose-700">
                        {error}
                    </p>
                )}
                <DialogFooter>
                    <button
                        type="button"
                        className={orderButton}
                        disabled={busy}
                        onClick={() => setOpen(false)}
                    >
                        Chưa nhận hàng
                    </button>
                    <button
                        type="button"
                        className={primaryOrderButton}
                        disabled={busy}
                        onClick={async () => {
                            setBusy(true);
                            setError('');
                            try {
                                await cartRequest(
                                    `/api/customer/orders/sub-orders/${id}/confirm-received`,
                                    'POST',
                                    {},
                                );
                                await onConfirmed();
                                setOpen(false);
                            } catch (caught) {
                                setError(errorMessage(caught));
                            } finally {
                                setBusy(false);
                            }
                        }}
                    >
                        {busy ? 'Đang xác nhận…' : 'Xác nhận đã nhận đủ hàng'}
                    </button>
                </DialogFooter>
            </DialogContent>
        </Dialog>
    );
}
