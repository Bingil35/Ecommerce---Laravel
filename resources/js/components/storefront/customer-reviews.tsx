import { useState } from 'react';
import { Pager, useCommerce } from '@/components/commerce';
import type { Page } from '@/components/commerce';

type Review = { id: string; rating: number; body: string; created_at: string };
export function CustomerReviews({ productId }: { productId: string }) {
    const [page, setPage] = useState(1);
    const { data, error } = useCommerce<Page<Review>>(
        `/api/public/products/${productId}/approved-reviews?page=${page}`,
    );
    return (
        <section className="space-y-3 rounded-xl bg-white p-5">
            <h2 className="text-lg font-semibold">Đánh giá từ khách đã mua</h2>
            {error && <p role="alert">{error}</p>}
            {data?.data.length === 0 && <p>Chưa có đánh giá được duyệt.</p>}
            {data?.data.map((review) => (
                <article key={review.id} className="border-t py-3">
                    <p>{review.rating} / 5 sao</p>
                    <p className="whitespace-pre-wrap">{review.body}</p>
                </article>
            ))}
            {data && data.last_page > 1 && (
                <Pager page={page} last={data.last_page} onPage={setPage} />
            )}
        </section>
    );
}
