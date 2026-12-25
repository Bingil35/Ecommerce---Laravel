import { Head } from '@inertiajs/react';
import { useState } from 'react';
import {
    action,
    CommerceShell,
    field,
    Pager,
    useCommerce,
} from '@/components/commerce';
import type { Page } from '@/components/commerce';
import { cartRequest, errorMessage } from '@/lib/cart-api';

type Review = {
    id: string;
    rating: number;
    body: string;
    status: string;
    moderation_note: string | null;
};
export default function Reviews() {
    const [page, setPage] = useState(1);
    const { data, error, load } = useCommerce<Page<Review>>(
        `/api/admin/customer-reviews?page=${page}`,
    );
    return (
        <>
            <Head title="Duyệt đánh giá" />
            <CommerceShell title="Duyệt đánh giá sau mua">
                <p role="alert">{error}</p>
                {data?.data.map((review) => (
                    <Decision key={review.id} review={review} onSaved={load} />
                ))}
                {data?.data.length === 0 && <p>Chưa có đánh giá.</p>}
                {data && (
                    <Pager page={page} last={data.last_page} onPage={setPage} />
                )}
            </CommerceShell>
        </>
    );
}
function Decision({
    review,
    onSaved,
}: {
    review: Review;
    onSaved: () => Promise<void>;
}) {
    const [note, setNote] = useState(review.moderation_note ?? '');
    const [message, setMessage] = useState('');
    const [busy, setBusy] = useState(false);
    const decide = async (status: string) => {
        setBusy(true);
        try {
            await cartRequest(
                `/api/admin/customer-reviews/${review.id}`,
                'PATCH',
                { status, note },
            );
            await onSaved();
        } catch (caught) {
            setMessage(errorMessage(caught));
        } finally {
            setBusy(false);
        }
    };
    return (
        <article className="mb-4 space-y-3 rounded bg-white p-5">
            <p>
                {review.rating} sao · {review.status}
            </p>
            <p className="whitespace-pre-wrap">{review.body}</p>
            <label className="block">
                Ghi chú
                <input
                    className={field}
                    maxLength={1000}
                    value={note}
                    onChange={(event) => setNote(event.target.value)}
                />
            </label>
            <p role="status">{message}</p>
            <div className="flex gap-3">
                <button
                    className={action}
                    disabled={busy}
                    onClick={() => void decide('APPROVED')}
                >
                    Duyệt
                </button>
                <button
                    className={action}
                    disabled={busy}
                    onClick={() => void decide('REJECTED')}
                >
                    Từ chối / ẩn
                </button>
            </div>
        </article>
    );
}
