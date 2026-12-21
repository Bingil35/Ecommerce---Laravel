import { Head, Link, router } from '@inertiajs/react';
import {
    ArrowUpRight,
    Bell,
    LoaderCircle,
    MessageSquareText,
    Store,
    ThumbsUp,
} from 'lucide-react';
import { useState } from 'react';
import type { FormEvent, ReactNode } from 'react';
import { toast } from 'sonner';
import { formatDateTime } from '@/components/storefront/order-status-badge';
import { StarRating } from '@/components/storefront/star-rating';
import { Button } from '@/components/ui/button';
import { cartRequest, errorMessage } from '@/lib/cart-api';
import { formatNumber } from '@/lib/storefront';
import { cn } from '@/lib/utils';
import { reply as replyApi } from '@/routes/api/shop-owner/reviews';
import { show as productPage } from '@/routes/products';
import { index } from '@/routes/shop-owner/reviews';
import type {
    ReviewNotification,
    ShopReview,
    ShopReviewFilter,
    ShopReviewPage,
} from '@/types';

/** Khớp StoreReviewRequest::CONTENT_MAX. */
const CONTENT_MAX = 1000;

type Filters = { filter: ShopReviewFilter | null; rating: number | null };

const TABS: { value: ShopReviewFilter | null; label: string }[] = [
    { value: null, label: 'Tất cả' },
    { value: 'unreplied', label: 'Chưa trả lời' },
    { value: 'replied', label: 'Đã trả lời' },
];

/** Đánh giá sản phẩm của shop (SCRUM-98): xem và trả lời khách. */
export default function ShopReviews({
    shopName,
    reviews,
    filters,
    updates,
}: {
    shopName: string;
    reviews: ShopReviewPage;
    filters: Filters;
    updates: ReviewNotification[];
}) {
    const [loading, setLoading] = useState(false);

    const visit = (next: Partial<Filters> & { page?: number }) => {
        const merged = { ...filters, ...next };
        router.get(
            index.url(),
            {
                filter: merged.filter ?? undefined,
                rating: merged.rating ?? undefined,
                page: next.page && next.page > 1 ? next.page : undefined,
            },
            {
                preserveState: true,
                preserveScroll: next.page === undefined,
                onStart: () => setLoading(true),
                onFinish: () => setLoading(false),
            },
        );
    };

    const { summary, pagination } = reviews;

    return (
        <main className="mx-auto w-full max-w-5xl space-y-6 px-4 py-6 md:px-8 md:py-8">
            <Head title="Đánh giá sản phẩm" />
            <header className="flex items-center gap-4">
                <div className="grid size-12 shrink-0 place-items-center rounded-xl bg-amber-100 text-amber-700 dark:bg-amber-950 dark:text-amber-300">
                    <MessageSquareText className="size-6" aria-hidden="true" />
                </div>
                <div>
                    <p className="text-sm text-muted-foreground">{shopName}</p>
                    <h1 className="text-2xl font-semibold tracking-tight md:text-3xl">
                        Đánh giá sản phẩm
                    </h1>
                </div>
            </header>

            <section
                aria-label="Tổng quan đánh giá"
                className="grid gap-3 sm:grid-cols-3"
            >
                <Stat label="Điểm trung bình">
                    <span className="flex items-center gap-2">
                        {summary.count > 0
                            ? Number(summary.average).toFixed(1)
                            : '–'}
                        <StarRating value={Number(summary.average)} />
                    </span>
                </Stat>
                <Stat label="Tổng số đánh giá">
                    {formatNumber(summary.count)}
                </Stat>
                <Stat label="Chưa trả lời">
                    <span
                        className={cn(
                            summary.unreplied > 0 && 'text-amber-600',
                        )}
                    >
                        {formatNumber(summary.unreplied)}
                    </span>
                </Stat>
            </section>

            {updates.length > 0 && (
                <section
                    aria-label="Thông báo đánh giá mới"
                    className="rounded-xl border bg-card px-4 py-3 shadow-sm sm:px-6"
                >
                    <h2 className="flex items-center gap-2 font-semibold">
                        <Bell
                            className="size-4 text-amber-600"
                            aria-hidden="true"
                        />
                        Đánh giá mới
                    </h2>
                    <ul className="mt-2 divide-y">
                        {updates.map((update) => (
                            <li key={update.id} className="py-2 text-sm">
                                <span className="flex flex-wrap items-baseline justify-between gap-x-4">
                                    <span className="font-medium">
                                        {update.title}
                                    </span>
                                    <span className="text-xs text-muted-foreground">
                                        {formatDateTime(update.createdAt)}
                                    </span>
                                </span>
                                <span className="text-muted-foreground">
                                    {update.content}
                                </span>
                            </li>
                        ))}
                    </ul>
                </section>
            )}

            <section
                aria-label="Danh sách đánh giá"
                className="overflow-hidden rounded-xl border bg-card shadow-sm"
            >
                <div className="flex flex-wrap items-center justify-between gap-3 border-b px-4 py-4 sm:px-6">
                    <div
                        role="group"
                        aria-label="Lọc theo trả lời"
                        className="flex flex-wrap gap-2"
                    >
                        {TABS.map((tab) => (
                            <Button
                                key={tab.label}
                                type="button"
                                size="sm"
                                variant={
                                    filters.filter === tab.value
                                        ? 'default'
                                        : 'outline'
                                }
                                aria-pressed={filters.filter === tab.value}
                                onClick={() => visit({ filter: tab.value })}
                            >
                                {tab.label}
                                {tab.value === 'unreplied' &&
                                    summary.unreplied > 0 &&
                                    ` (${formatNumber(summary.unreplied)})`}
                            </Button>
                        ))}
                    </div>
                    <label className="flex items-center gap-2 text-sm text-muted-foreground">
                        Số sao
                        <select
                            value={filters.rating ?? ''}
                            onChange={(event) =>
                                visit({
                                    rating: event.target.value
                                        ? Number(event.target.value)
                                        : null,
                                })
                            }
                            className="h-9 rounded-md border bg-background px-2 text-sm text-foreground"
                        >
                            <option value="">Tất cả</option>
                            {[5, 4, 3, 2, 1].map((star) => (
                                <option key={star} value={star}>
                                    {star} sao
                                </option>
                            ))}
                        </select>
                    </label>
                </div>

                <div
                    aria-busy={loading}
                    className={cn(loading && 'opacity-60')}
                >
                    {reviews.items.length === 0 ? (
                        <p className="px-6 py-12 text-center text-sm text-muted-foreground">
                            {summary.count === 0
                                ? 'Shop chưa có đánh giá nào.'
                                : 'Không có đánh giá phù hợp bộ lọc.'}
                        </p>
                    ) : (
                        <ul className="divide-y">
                            {reviews.items.map((review) => (
                                <ReviewRow key={review.id} review={review} />
                            ))}
                        </ul>
                    )}
                </div>

                {pagination.lastPage > 1 && (
                    <nav
                        aria-label="Phân trang đánh giá"
                        className="flex items-center justify-between gap-3 border-t px-4 py-3 text-sm sm:px-6"
                    >
                        <span className="text-muted-foreground">
                            Trang {pagination.page}/{pagination.lastPage} ·{' '}
                            {formatNumber(pagination.total)} đánh giá
                        </span>
                        <div className="flex gap-2">
                            <Button
                                type="button"
                                size="sm"
                                variant="outline"
                                disabled={pagination.page <= 1 || loading}
                                onClick={() =>
                                    visit({ page: pagination.page - 1 })
                                }
                            >
                                Trang trước
                            </Button>
                            <Button
                                type="button"
                                size="sm"
                                variant="outline"
                                disabled={
                                    pagination.page >= pagination.lastPage ||
                                    loading
                                }
                                onClick={() =>
                                    visit({ page: pagination.page + 1 })
                                }
                            >
                                Trang sau
                            </Button>
                        </div>
                    </nav>
                )}
            </section>
        </main>
    );
}

function Stat({ label, children }: { label: string; children: ReactNode }) {
    return (
        <div className="rounded-xl border bg-card p-4 shadow-sm">
            <p className="text-sm text-muted-foreground">{label}</p>
            <div className="mt-1 text-2xl font-semibold">{children}</div>
        </div>
    );
}

function ReviewRow({ review }: { review: ShopReview }) {
    return (
        <li className="space-y-3 px-4 py-5 sm:px-6">
            <div className="flex flex-wrap items-start justify-between gap-2">
                <div className="min-w-0">
                    <Link
                        href={productPage(review.product.slug)}
                        className="inline-flex items-center gap-1 font-medium hover:underline"
                    >
                        {review.product.name}
                        <ArrowUpRight className="size-3.5" aria-hidden="true" />
                    </Link>
                    <p className="text-xs text-muted-foreground">
                        {review.author} · {formatDateTime(review.createdAt)}
                        {review.variant && ` · Phân loại: ${review.variant}`}
                    </p>
                </div>
                <span className="flex items-center gap-3 text-sm text-muted-foreground">
                    <StarRating value={review.rating} />
                    {review.likes > 0 && (
                        <span className="inline-flex items-center gap-1">
                            <ThumbsUp className="size-3.5" aria-hidden="true" />
                            {formatNumber(review.likes)}
                        </span>
                    )}
                </span>
            </div>

            {review.content ? (
                <p className="text-sm leading-6 break-words whitespace-pre-line">
                    {review.content}
                </p>
            ) : (
                <p className="text-sm text-muted-foreground italic">
                    Khách chỉ chấm điểm, không viết nhận xét.
                </p>
            )}

            {review.reply ? (
                <div className="space-y-1 rounded-lg bg-muted/60 p-3 text-sm">
                    <p className="flex items-center gap-1.5 font-medium">
                        <Store className="size-4" aria-hidden="true" />
                        Shop đã trả lời ·{' '}
                        <span className="font-normal text-muted-foreground">
                            {formatDateTime(review.reply.createdAt)}
                        </span>
                    </p>
                    <p className="leading-6 break-words whitespace-pre-line">
                        {review.reply.content}
                    </p>
                </div>
            ) : (
                <ReplyForm review={review} />
            )}
        </li>
    );
}

function ReplyForm({ review }: { review: ShopReview }) {
    const [content, setContent] = useState('');
    const [sending, setSending] = useState(false);
    const [error, setError] = useState<string | null>(null);
    const fieldId = `reply-${review.id}`;

    const submit = async (event: FormEvent<HTMLFormElement>) => {
        event.preventDefault();
        if (sending) {
            return;
        }

        setSending(true);
        setError(null);
        try {
            await cartRequest<ShopReview>(replyApi.url(review.id), 'POST', {
                content,
            });
            toast.success('Đã gửi trả lời. Khách sẽ nhận được thông báo.');
            router.reload({ only: ['reviews'] });
        } catch (caught) {
            setError(errorMessage(caught));
        } finally {
            setSending(false);
        }
    };

    return (
        <form onSubmit={(event) => void submit(event)} className="space-y-2">
            <label htmlFor={fieldId} className="sr-only">
                Trả lời đánh giá của {review.author}
            </label>
            <textarea
                id={fieldId}
                value={content}
                onChange={(event) => {
                    setContent(event.target.value);
                    setError(null);
                }}
                rows={2}
                maxLength={CONTENT_MAX}
                disabled={sending}
                placeholder="Viết trả lời cho khách..."
                aria-invalid={Boolean(error)}
                aria-describedby={`${fieldId}-error`}
                className="w-full rounded-md border bg-background p-3 text-sm outline-none focus-visible:ring-2 focus-visible:ring-ring"
            />
            {error && (
                <p
                    id={`${fieldId}-error`}
                    role="alert"
                    className="text-sm text-destructive"
                >
                    {error}
                </p>
            )}
            <div className="flex justify-end">
                <Button
                    type="submit"
                    size="sm"
                    disabled={sending || content.trim().length === 0}
                >
                    {sending && (
                        <LoaderCircle
                            className="animate-spin"
                            aria-hidden="true"
                        />
                    )}
                    Gửi trả lời
                </Button>
            </div>
        </form>
    );
}
