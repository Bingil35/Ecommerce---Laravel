import { CheckCircle2, Star } from 'lucide-react';
import { useState } from 'react';
import { primaryOrderButton } from '@/components/orders/customer-order-ui';
import { cartRequest, errorMessage } from '@/lib/cart-api';
import { cn } from '@/lib/utils';
import type { OrderReview } from '@/types/order';

export function ProductReview({
    suborder,
    product,
    name,
    review,
    onSaved,
}: {
    suborder: string;
    product: string;
    name: string;
    review?: OrderReview;
    onSaved: () => Promise<void>;
}) {
    const [rating, setRating] = useState(5);
    const [body, setBody] = useState('');
    const [busy, setBusy] = useState(false);
    const [error, setError] = useState('');
    if (review)
        return (
            <div className="rounded-lg bg-kala-page p-4">
                <p className="flex items-center gap-2 text-sm font-medium">
                    <CheckCircle2
                        className="size-4 text-kala-blue"
                        aria-hidden
                    />
                    {name}
                </p>
                <p className="mt-2 text-xs text-kala-muted">
                    {review.rating} / 5 sao ·{' '}
                    {review.status === 'APPROVED'
                        ? 'Đã được duyệt'
                        : review.status === 'REJECTED'
                          ? 'Chưa được duyệt'
                          : 'Đang chờ duyệt'}
                </p>
                <p className="mt-2 text-sm break-words whitespace-pre-wrap">
                    {review.body}
                </p>
                {review.moderation_note && (
                    <p className="mt-2 text-xs text-kala-muted">
                        Ghi chú: {review.moderation_note}
                    </p>
                )}
            </div>
        );
    return (
        <form
            className="space-y-3 rounded-lg border border-kala-field-border/70 p-4"
            onSubmit={async (event) => {
                event.preventDefault();
                setBusy(true);
                setError('');
                try {
                    await cartRequest(
                        `/api/customer/purchases/${suborder}/reviews`,
                        'POST',
                        { productId: product, rating, body },
                    );
                    await onSaved();
                } catch (caught) {
                    setError(errorMessage(caught));
                } finally {
                    setBusy(false);
                }
            }}
        >
            <h3 className="text-sm font-medium">{name}</h3>
            <fieldset disabled={busy} className="space-y-3">
                <legend className="sr-only">Đánh giá {name}</legend>
                <div
                    role="group"
                    aria-label="Số sao đánh giá"
                    className="flex gap-1"
                >
                    {[1, 2, 3, 4, 5].map((star) => (
                        <button
                            key={star}
                            type="button"
                            aria-label={`${star} sao`}
                            aria-pressed={rating === star}
                            onClick={() => setRating(star)}
                            className="rounded p-1 focus-visible:outline-2 focus-visible:outline-kala-blue"
                        >
                            <Star
                                className={cn(
                                    'size-6',
                                    star <= rating
                                        ? 'fill-amber-400 text-amber-400'
                                        : 'text-slate-300',
                                )}
                                aria-hidden
                            />
                        </button>
                    ))}
                </div>
                <label className="block text-sm">
                    Chia sẻ trải nghiệm
                    <textarea
                        required
                        minLength={5}
                        maxLength={2000}
                        rows={3}
                        value={body}
                        onChange={(event) => setBody(event.target.value)}
                        placeholder="Sản phẩm có đúng như bạn mong đợi?"
                        className="mt-2 w-full rounded-lg border border-kala-field-border bg-white p-3 outline-none focus:border-kala-blue"
                    />
                </label>
                {error && (
                    <p role="alert" className="text-sm text-rose-700">
                        {error}
                    </p>
                )}
                <button className={primaryOrderButton} disabled={busy}>
                    {busy ? 'Đang gửi…' : 'Gửi đánh giá'}
                </button>
            </fieldset>
        </form>
    );
}
