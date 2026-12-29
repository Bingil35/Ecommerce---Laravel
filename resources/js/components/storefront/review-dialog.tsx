import { LoaderCircle } from 'lucide-react';
import { useState } from 'react';
import type { FormEvent } from 'react';
import { StarInput } from '@/components/storefront/star-rating';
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
import { store } from '@/routes/api/customer/reviews';
import type { ProductReview } from '@/types';

/** Khớp StoreReviewRequest::CONTENT_MAX. */
const CONTENT_MAX = 1000;

export type ReviewTarget = {
    suborderId: string;
    variantId: string;
    productName: string;
    shopName: string;
};

/** Khách đánh giá một sản phẩm đã nhận (SCRUM-98): chọn sao, nhận xét không bắt buộc. */
export function ReviewDialog({
    target,
    onClose,
    onReviewed,
}: {
    target: ReviewTarget | null;
    onClose: () => void;
    onReviewed: (review: ProductReview) => void;
}) {
    const [rating, setRating] = useState(0);
    const [content, setContent] = useState('');
    const [sending, setSending] = useState(false);
    const [error, setError] = useState<string | null>(null);

    const reset = () => {
        setRating(0);
        setContent('');
        setError(null);
    };

    const submit = async (event: FormEvent<HTMLFormElement>) => {
        event.preventDefault();
        if (!target || sending) {
            return;
        }
        if (rating === 0) {
            setError('Vui lòng chọn số sao.');

            return;
        }

        setSending(true);
        setError(null);
        try {
            const review = await cartRequest<ProductReview>(
                store.url(),
                'POST',
                {
                    suborderId: target.suborderId,
                    variantId: target.variantId,
                    rating,
                    content,
                },
            );
            reset();
            onReviewed(review);
        } catch (caught) {
            setError(errorMessage(caught));
        } finally {
            setSending(false);
        }
    };

    return (
        <Dialog
            open={target !== null}
            onOpenChange={(open) => {
                if (!open && !sending) {
                    reset();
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
                        <DialogTitle>Đánh giá sản phẩm</DialogTitle>
                        <DialogDescription>
                            {target?.productName} · {target?.shopName}
                        </DialogDescription>
                    </DialogHeader>

                    <StarInput
                        value={rating}
                        onChange={(value) => {
                            setRating(value);
                            setError(null);
                        }}
                        disabled={sending}
                    />

                    <div className="space-y-1">
                        <label
                            htmlFor="review-content"
                            className="text-sm font-medium text-kala-navy"
                        >
                            Nhận xét (không bắt buộc)
                        </label>
                        <textarea
                            id="review-content"
                            value={content}
                            onChange={(event) => setContent(event.target.value)}
                            rows={4}
                            maxLength={CONTENT_MAX}
                            disabled={sending}
                            placeholder="Chất lượng sản phẩm, đóng gói, giao hàng..."
                            aria-invalid={Boolean(error)}
                            aria-describedby="review-error review-count"
                            className="w-full rounded-lg border border-kala-field-border p-3 text-sm outline-none focus-visible:border-kala-blue"
                        />
                        <p
                            id="review-count"
                            className="text-right text-xs text-kala-muted"
                        >
                            {content.length}/{CONTENT_MAX}
                        </p>
                        {error && (
                            <p
                                id="review-error"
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
                            onClick={() => {
                                reset();
                                onClose();
                            }}
                        >
                            Để sau
                        </Button>
                        <Button
                            type="submit"
                            disabled={sending}
                            className="bg-kala-blue text-white hover:bg-kala-blue-hover"
                        >
                            {sending && (
                                <LoaderCircle
                                    className="animate-spin"
                                    aria-hidden="true"
                                />
                            )}
                            Gửi đánh giá
                        </Button>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    );
}
