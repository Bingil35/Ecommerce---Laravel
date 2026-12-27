import { Head, Link, router } from '@inertiajs/react';
import {
    ArrowLeft,
    CircleCheck,
    LoaderCircle,
    MapPin,
    Star,
    Store,
    XCircle,
} from 'lucide-react';
import { useState } from 'react';
import type { FormEvent } from 'react';
import { toast } from 'sonner';
import {
    OrderStatusBadge,
    PAYMENT_LABELS,
    formatDateTime,
} from '@/components/storefront/order-status-badge';
import { ReviewDialog } from '@/components/storefront/review-dialog';
import type { ReviewTarget } from '@/components/storefront/review-dialog';
import { StorefrontShell } from '@/components/storefront/storefront-shell';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { cartRequest, errorMessage } from '@/lib/cart-api';
import { formatPrice } from '@/lib/storefront';
import { orders as ordersPage } from '@/routes/account';
import { cancel, confirmReceived } from '@/routes/api/customer/orders';
import { show as productPage } from '@/routes/products';
import type { OrderDetail } from '@/types';

type Suborder = OrderDetail['suborders'][number];
type Item = Suborder['items'][number];

const QUICK_REASONS = [
    'Đổi ý, không muốn mua nữa',
    'Muốn đổi địa chỉ nhận hàng',
    'Đặt nhầm sản phẩm hoặc số lượng',
    'Tìm được nơi khác giá tốt hơn',
];

export default function Order({ order }: { order: OrderDetail }) {
    const [cancelling, setCancelling] = useState<Suborder | null>(null);
    const [reviewing, setReviewing] = useState<ReviewTarget | null>(null);
    // Đơn con đang có yêu cầu hủy/xác nhận chạy. Mỗi phản hồi thay cả đơn tổng, nên trong lúc chờ
    // khóa nút của mọi đơn con để phản hồi cũ không ghi đè trạng thái mới hơn.
    const [busy, setBusy] = useState<string | null>(null);

    const update = (next: OrderDetail, message: string) => {
        // Giữ props trong lịch sử trình duyệt khớp dữ liệu mới.
        router.replaceProp('order', next);
        router.flushAll();
        toast.success(message);
    };

    const confirm = async (suborder: Suborder) => {
        if (busy !== null) {
            return;
        }

        setBusy(suborder.id);
        try {
            update(
                await cartRequest<OrderDetail>(
                    confirmReceived.url(suborder.id),
                    'POST',
                ),
                `Đã xác nhận nhận hàng từ ${suborder.shop.name}.`,
            );
        } catch (caught) {
            toast.error(errorMessage(caught));
        } finally {
            setBusy(null);
        }
    };

    return (
        <>
            <Head title={`Đơn ${order.orderCode}`} />
            <StorefrontShell>
                <section aria-labelledby="order-title" className="space-y-5">
                    <Link
                        href={ordersPage()}
                        className="inline-flex items-center gap-1 text-sm text-kala-muted hover:text-kala-blue"
                    >
                        <ArrowLeft className="size-4" aria-hidden="true" />
                        Đơn hàng của tôi
                    </Link>
                    <header className="flex flex-wrap items-end justify-between gap-3">
                        <div>
                            <h1
                                id="order-title"
                                className="text-2xl font-bold text-kala-navy"
                            >
                                Đơn {order.orderCode}
                            </h1>
                            <p className="text-sm text-kala-muted">
                                Đặt lúc {formatDateTime(order.createdAt)} ·{' '}
                                {PAYMENT_LABELS[order.paymentStatus] ??
                                    order.paymentStatus}
                            </p>
                        </div>
                        <p className="text-right">
                            <span className="block text-xs text-kala-muted">
                                Tổng thanh toán
                            </span>
                            <span className="text-xl font-bold text-kala-blue">
                                {formatPrice(order.total)}
                            </span>
                        </p>
                    </header>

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
                        <SuborderCard
                            key={suborder.id}
                            suborder={suborder}
                            confirming={busy === suborder.id}
                            locked={busy !== null}
                            onCancel={() => setCancelling(suborder)}
                            onConfirm={() => void confirm(suborder)}
                            onReview={(item) => {
                                if (item.variantId) {
                                    setReviewing({
                                        suborderId: suborder.id,
                                        variantId: item.variantId,
                                        productName: item.productName,
                                        shopName: suborder.shop.name,
                                    });
                                }
                            }}
                        />
                    ))}
                </section>
            </StorefrontShell>

            <CancelDialog
                suborder={cancelling}
                onClose={() => setCancelling(null)}
                onSending={(sending) =>
                    setBusy(sending ? (cancelling?.id ?? null) : null)
                }
                onCancelled={(next, shopName) => {
                    setCancelling(null);
                    update(next, `Đã hủy đơn của ${shopName}.`);
                }}
            />

            <ReviewDialog
                target={reviewing}
                onClose={() => setReviewing(null)}
                onReviewed={() => {
                    setReviewing(null);
                    toast.success('Cảm ơn bạn đã đánh giá sản phẩm.');
                    // Tải lại đơn để dòng hàng chuyển sang "Đã đánh giá".
                    router.reload({ only: ['order'] });
                }}
            />
        </>
    );
}

function SuborderCard({
    suborder,
    confirming,
    locked,
    onCancel,
    onConfirm,
    onReview,
}: {
    suborder: Suborder;
    confirming: boolean;
    locked: boolean;
    onCancel: () => void;
    onConfirm: () => void;
    onReview: (item: Item) => void;
}) {
    return (
        <section
            aria-label={`Đơn của ${suborder.shop.name}`}
            className="overflow-hidden rounded-xl bg-white"
        >
            <header className="flex items-center justify-between gap-2 border-b border-kala-field-border/60 px-4 py-3">
                <span className="flex min-w-0 items-center gap-2 font-semibold text-kala-navy">
                    <Store className="size-4 shrink-0" aria-hidden="true" />
                    <span className="truncate">{suborder.shop.name}</span>
                </span>
                <OrderStatusBadge
                    status={suborder.status}
                    label={suborder.statusLabel}
                />
            </header>

            <ul className="divide-y divide-kala-field-border/60 text-sm">
                {suborder.items.map((item, index) => (
                    <li
                        key={`${item.productName}-${index}`}
                        className="flex items-center justify-between gap-3 px-4 py-3"
                    >
                        <span className="min-w-0">
                            {item.productSlug ? (
                                <Link
                                    href={productPage(item.productSlug)}
                                    className="block truncate text-kala-navy hover:text-kala-blue"
                                >
                                    {item.productName}
                                </Link>
                            ) : (
                                <span className="block truncate text-kala-navy">
                                    {item.productName}
                                </span>
                            )}
                            <span className="text-xs text-kala-muted">
                                {item.sku ? `${item.sku} · ` : ''}
                                {formatPrice(item.price)} × {item.quantity}
                            </span>
                        </span>
                        <span className="flex shrink-0 flex-col items-end gap-1">
                            <span className="font-medium text-kala-navy">
                                {formatPrice(item.lineTotal)}
                            </span>
                            {item.review ? (
                                <span className="inline-flex items-center gap-1 text-xs text-kala-muted">
                                    Đã đánh giá {item.review.rating}
                                    <Star
                                        className="size-3.5 fill-amber-400 text-amber-400"
                                        aria-label="sao"
                                    />
                                </span>
                            ) : (
                                item.canReview && (
                                    <button
                                        type="button"
                                        onClick={() => onReview(item)}
                                        className="rounded-full border border-kala-blue px-3 py-1 text-xs font-medium text-kala-blue outline-none hover:bg-kala-panel focus-visible:ring-2 focus-visible:ring-kala-blue"
                                    >
                                        Đánh giá
                                    </button>
                                )
                            )}
                        </span>
                    </li>
                ))}
            </ul>

            <dl className="space-y-1 border-t border-kala-field-border/60 px-4 py-3 text-sm">
                {Number(suborder.discountAmount) > 0 && (
                    <div className="flex justify-between text-emerald-700">
                        <dt>
                            Voucher {suborder.voucherCode}
                            {suborder.status === 'CANCELLED' &&
                                ' (đã hoàn lượt)'}
                        </dt>
                        <dd>−{formatPrice(suborder.discountAmount)}</dd>
                    </div>
                )}
                <div className="flex justify-between font-medium text-kala-navy">
                    <dt>Tổng của shop</dt>
                    <dd>{formatPrice(suborder.total)}</dd>
                </div>
            </dl>

            <details className="border-t border-kala-field-border/60 px-4 py-3 text-sm">
                <summary className="cursor-pointer font-medium text-kala-navy">
                    Lịch sử trạng thái ({suborder.history.length})
                </summary>
                <ol className="mt-3 space-y-3 border-l-2 border-kala-field-border pl-4">
                    {suborder.history.map((entry, index) => (
                        <li key={index} className="relative">
                            <span
                                aria-hidden="true"
                                className="absolute top-1.5 -left-[21px] size-2.5 rounded-full bg-kala-blue"
                            />
                            <p className="font-medium text-kala-navy">
                                {entry.newStatusLabel}
                            </p>
                            <p className="text-xs text-kala-muted">
                                {formatDateTime(entry.createdAt)} ·{' '}
                                {entry.actor}
                            </p>
                            {entry.note && (
                                <p className="text-xs break-words text-kala-muted">
                                    {entry.note}
                                </p>
                            )}
                        </li>
                    ))}
                </ol>
            </details>

            {(suborder.canCancel || suborder.canConfirmReceived) && (
                <footer className="flex flex-wrap justify-end gap-2 border-t border-kala-field-border/60 px-4 py-3">
                    {suborder.canCancel && (
                        <Button
                            type="button"
                            variant="outline"
                            onClick={onCancel}
                            disabled={locked}
                            className="rounded-full text-rose-600 hover:text-rose-700"
                        >
                            <XCircle aria-hidden="true" />
                            Hủy đơn
                        </Button>
                    )}
                    {suborder.canConfirmReceived && (
                        <Button
                            type="button"
                            onClick={onConfirm}
                            disabled={locked}
                            className="rounded-full bg-kala-blue text-white hover:bg-kala-blue-hover"
                        >
                            {confirming ? (
                                <LoaderCircle
                                    className="animate-spin"
                                    aria-hidden="true"
                                />
                            ) : (
                                <CircleCheck aria-hidden="true" />
                            )}
                            Đã nhận được hàng
                        </Button>
                    )}
                </footer>
            )}
        </section>
    );
}

function CancelDialog({
    suborder,
    onClose,
    onSending,
    onCancelled,
}: {
    suborder: Suborder | null;
    onClose: () => void;
    onSending: (sending: boolean) => void;
    onCancelled: (next: OrderDetail, shopName: string) => void;
}) {
    const [reason, setReason] = useState('');
    const [sending, setSending] = useState(false);
    const [error, setError] = useState<string | null>(null);

    const submit = async (event: FormEvent<HTMLFormElement>) => {
        event.preventDefault();
        if (!suborder || sending) {
            return;
        }

        setSending(true);
        onSending(true);
        setError(null);
        try {
            const next = await cartRequest<OrderDetail>(
                cancel.url(suborder.id),
                'POST',
                { reason },
            );
            setReason('');
            onCancelled(next, suborder.shop.name);
        } catch (caught) {
            setError(errorMessage(caught));
        } finally {
            setSending(false);
            onSending(false);
        }
    };

    return (
        <Dialog
            open={suborder !== null}
            onOpenChange={(open) => {
                if (!open && !sending) {
                    setError(null);
                    onClose();
                }
            }}
        >
            <DialogContent>
                <form
                    onSubmit={(event) => void submit(event)}
                    className="space-y-4"
                >
                    <DialogHeader>
                        <DialogTitle>
                            Hủy đơn của {suborder?.shop.name}
                        </DialogTitle>
                        <DialogDescription>
                            Hàng được trả lại cho cửa hàng và voucher của shop
                            được hoàn lượt dùng. Không thể hoàn tác.
                        </DialogDescription>
                    </DialogHeader>
                    <div className="flex flex-wrap gap-2">
                        {QUICK_REASONS.map((quick) => (
                            <button
                                key={quick}
                                type="button"
                                onClick={() => {
                                    setReason(quick);
                                    setError(null);
                                }}
                                className="rounded-full border border-kala-field-border px-3 py-1 text-xs text-kala-navy outline-none hover:border-kala-blue focus-visible:ring-2 focus-visible:ring-kala-blue"
                            >
                                {quick}
                            </button>
                        ))}
                    </div>
                    <div className="space-y-1">
                        <label
                            htmlFor="cancel-reason"
                            className="text-sm font-medium text-kala-navy"
                        >
                            Lý do hủy
                        </label>
                        <textarea
                            id="cancel-reason"
                            value={reason}
                            onChange={(event) => {
                                setReason(event.target.value);
                                setError(null);
                            }}
                            rows={3}
                            maxLength={500}
                            required
                            aria-invalid={Boolean(error)}
                            aria-describedby="cancel-reason-error"
                            className="w-full rounded-lg border border-kala-field-border p-3 text-sm outline-none focus-visible:border-kala-blue"
                        />
                        {error && (
                            <p
                                id="cancel-reason-error"
                                role="alert"
                                className="text-sm text-rose-600"
                            >
                                {error}
                            </p>
                        )}
                    </div>
                    <DialogFooter>
                        <Button
                            type="button"
                            variant="outline"
                            disabled={sending}
                            onClick={onClose}
                        >
                            Giữ đơn
                        </Button>
                        <Button
                            type="submit"
                            disabled={sending || reason.trim().length === 0}
                            className="bg-rose-600 text-white hover:bg-rose-700"
                        >
                            {sending && (
                                <LoaderCircle
                                    className="animate-spin"
                                    aria-hidden="true"
                                />
                            )}
                            Xác nhận hủy
                        </Button>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    );
}
