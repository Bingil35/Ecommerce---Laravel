import { Link, usePage } from '@inertiajs/react';
import { Store, ThumbsUp } from 'lucide-react';
import { useEffect, useRef, useState } from 'react';
import type { ReactNode } from 'react';
import { toast } from 'sonner';
import { formatDateTime } from '@/components/storefront/order-status-badge';
import { StarRating } from '@/components/storefront/star-rating';
import { Skeleton } from '@/components/ui/skeleton';
import { usePublicApi } from '@/hooks/use-public-api';
import { cartRequest, errorMessage } from '@/lib/cart-api';
import { formatNumber } from '@/lib/storefront';
import { cn } from '@/lib/utils';
import { login } from '@/routes';
import { like, likes, unlike } from '@/routes/api/customer/reviews';
import { reviews as reviewsApi } from '@/routes/api/public/products';
import type {
    ProductReview,
    ProductReviewPage,
    ReviewLikeState,
    ReviewSort,
} from '@/types';

/** Mục "Đánh giá sản phẩm" ở trang chi tiết (SCRUM-98): dữ liệu công khai, nút thích cần đăng nhập tài khoản khách. */
export function ProductReviews({ slug }: { slug: string }) {
    const { auth } = usePage().props;
    const signedIn = Boolean(auth.user);
    const canLike = signedIn && auth.roles.includes('CUSTOMER');

    return (
        <ProductReviewList
            key={`${slug}:${auth.user?.id ?? 'guest'}:${canLike}`}
            slug={slug}
            signedIn={signedIn}
            canLike={canLike}
        />
    );
}

function ProductReviewList({
    slug,
    signedIn,
    canLike,
}: {
    slug: string;
    signedIn: boolean;
    canLike: boolean;
}) {
    const [rating, setRating] = useState<number | null>(null);
    const [sort, setSort] = useState<ReviewSort>('newest');
    const [page, setPage] = useState(1);

    const query: Record<string, string | number> = {};
    if (rating !== null) {
        query.rating = rating;
    }
    if (sort !== 'newest') {
        query.sort = sort;
    }
    if (page > 1) {
        query.page = page;
    }
    const result = usePublicApi<ProductReviewPage>(
        reviewsApi.url(slug, { query }),
    );
    const data = result.data ?? result.previousData;
    const ids = result.data?.items.map((review) => review.id) ?? [];
    const idsKey = ids.join(',');

    const [likesAttempt, setLikesAttempt] = useState(0);
    const likesKey = `${likesAttempt}:${idsKey}`;
    const [likesResult, setLikesResult] = useState<
        { key: string; liked: string[] } | { key: string; error: string } | null
    >(null);
    const [overrides, setOverrides] = useState<Record<string, ReviewLikeState>>(
        {},
    );
    const [savingLike, setSavingLike] = useState(false);
    const likeInFlight = useRef(false);

    useEffect(() => {
        if (!canLike || idsKey === '') {
            return;
        }

        let active = true;
        cartRequest<{ liked: string[] }>(
            likes.url({ query: { ids: idsKey.split(',') } }),
        ).then(
            (state) => {
                if (active) {
                    setLikesResult({ key: likesKey, liked: state.liked });
                }
            },
            (caught: unknown) => {
                if (active) {
                    setLikesResult({
                        key: likesKey,
                        error: errorMessage(caught),
                    });
                }
            },
        );

        return () => {
            active = false;
        };
    }, [canLike, idsKey, likesKey]);

    const currentLikes =
        idsKey !== '' && likesResult?.key === likesKey ? likesResult : null;
    const loadedLikes =
        currentLikes && 'liked' in currentLikes ? currentLikes.liked : null;
    const likeError =
        currentLikes && 'error' in currentLikes ? currentLikes.error : null;

    const toggleLike = async (review: ProductReview) => {
        if (!canLike || loadedLikes === null || likeInFlight.current) {
            return;
        }

        const liked =
            overrides[review.id]?.liked ?? loadedLikes.includes(review.id);
        likeInFlight.current = true;
        setSavingLike(true);
        try {
            const next = liked
                ? await cartRequest<ReviewLikeState>(
                      unlike.url(review.id),
                      'DELETE',
                  )
                : await cartRequest<ReviewLikeState>(
                      like.url(review.id),
                      'PUT',
                  );
            setOverrides((all) => ({ ...all, [review.id]: next }));
        } catch (caught) {
            toast.error(errorMessage(caught));
            // A lost response can hide a successful write: read back before allowing another toggle.
            setOverrides((all) => {
                const remaining = { ...all };
                delete remaining[review.id];
                return remaining;
            });
            setLikesAttempt((previous) => previous + 1);
            result.retry();
        } finally {
            likeInFlight.current = false;
            setSavingLike(false);
        }
    };

    const choose = (next: { rating?: number | null; sort?: ReviewSort }) => {
        if (next.rating !== undefined) {
            setRating(next.rating);
        }
        if (next.sort !== undefined) {
            setSort(next.sort);
        }
        setPage(1);
    };

    return (
        <section
            id="product-reviews"
            aria-labelledby="product-reviews-title"
            className="scroll-mt-24 space-y-5 rounded-xl bg-white p-5"
        >
            <h2
                id="product-reviews-title"
                className="text-lg font-semibold text-kala-navy"
            >
                Đánh giá sản phẩm
            </h2>

            {/* Lỗi luôn hiện kèm nút thử lại, kể cả khi vẫn giữ danh sách của lựa chọn trước để trang không nhảy. */}
            {result.error && (
                <div
                    role="alert"
                    className="flex flex-wrap items-center gap-3 rounded-lg bg-rose-50 px-3 py-2 text-sm text-rose-600"
                >
                    {data
                        ? `Không tải được đánh giá theo lựa chọn này, đang hiện kết quả trước đó. ${result.error.message}`
                        : result.error.message}
                    <button
                        type="button"
                        onClick={result.retry}
                        className="rounded-full border border-kala-blue bg-white px-3 py-1 text-kala-blue hover:bg-kala-panel"
                    >
                        Thử lại
                    </button>
                </div>
            )}

            {canLike && likeError && (
                <div
                    role="alert"
                    className="flex flex-wrap items-center gap-3 rounded-lg bg-rose-50 px-3 py-2 text-sm text-rose-600"
                >
                    Không tải được trạng thái hữu ích. {likeError}
                    <button
                        type="button"
                        onClick={() =>
                            setLikesAttempt((previous) => previous + 1)
                        }
                        className="rounded-full border border-kala-blue bg-white px-3 py-1 text-kala-blue hover:bg-kala-panel"
                    >
                        Thử lại trạng thái hữu ích
                    </button>
                </div>
            )}

            {!data ? (
                !result.error && <ReviewsSkeleton />
            ) : (
                <>
                    <Summary
                        summary={data.summary}
                        rating={rating}
                        onRating={(value) => choose({ rating: value })}
                    />

                    {data.summary.count > 0 && (
                        <div className="flex flex-wrap items-center justify-between gap-3">
                            <div
                                role="group"
                                aria-label="Lọc theo số sao"
                                className="flex flex-wrap gap-2"
                            >
                                <FilterChip
                                    active={rating === null}
                                    onClick={() => choose({ rating: null })}
                                >
                                    Tất cả ({formatNumber(data.summary.count)})
                                </FilterChip>
                                {data.summary.distribution.map((row) => (
                                    <FilterChip
                                        key={row.rating}
                                        active={rating === row.rating}
                                        onClick={() =>
                                            choose({ rating: row.rating })
                                        }
                                    >
                                        {row.rating} sao (
                                        {formatNumber(row.count)})
                                    </FilterChip>
                                ))}
                            </div>
                            <label className="flex items-center gap-2 text-sm text-kala-muted">
                                Sắp xếp
                                <select
                                    value={sort}
                                    onChange={(event) =>
                                        choose({
                                            sort: event.target
                                                .value as ReviewSort,
                                        })
                                    }
                                    className="rounded-lg border border-kala-field-border bg-white px-2 py-1.5 text-sm text-kala-navy outline-none focus-visible:border-kala-blue"
                                >
                                    <option value="newest">Mới nhất</option>
                                    <option value="helpful">
                                        Hữu ích nhất
                                    </option>
                                </select>
                            </label>
                        </div>
                    )}

                    <div
                        aria-busy={result.loading}
                        className={cn(
                            'space-y-4',
                            result.loading && 'opacity-60',
                        )}
                    >
                        {data.items.length === 0 ? (
                            <p className="rounded-lg bg-kala-page px-4 py-8 text-center text-sm text-kala-muted">
                                {rating === null
                                    ? 'Chưa có đánh giá nào. Khách đã mua và nhận hàng có thể đánh giá trong mục "Đơn hàng của tôi".'
                                    : `Chưa có đánh giá ${rating} sao.`}
                            </p>
                        ) : (
                            <ul className="divide-y divide-kala-field-border/60">
                                {data.items.map((review) => (
                                    <ReviewItem
                                        key={review.id}
                                        review={review}
                                        liked={
                                            loadedLikes === null
                                                ? undefined
                                                : (overrides[review.id]
                                                      ?.liked ??
                                                  loadedLikes.includes(
                                                      review.id,
                                                  ))
                                        }
                                        likes={
                                            overrides[review.id]?.likes ??
                                            review.likes
                                        }
                                        saving={savingLike}
                                        canLike={canLike}
                                        signedIn={signedIn}
                                        onLike={() => void toggleLike(review)}
                                    />
                                ))}
                            </ul>
                        )}
                    </div>

                    {data.pagination.lastPage > 1 && (
                        <nav
                            aria-label="Phân trang đánh giá"
                            className="flex items-center justify-center gap-3 text-sm"
                        >
                            <PageButton
                                disabled={page <= 1 || result.loading}
                                onClick={() => setPage(page - 1)}
                            >
                                Trang trước
                            </PageButton>
                            <span className="text-kala-muted">
                                Trang {data.pagination.page}/
                                {data.pagination.lastPage}
                            </span>
                            <PageButton
                                disabled={
                                    page >= data.pagination.lastPage ||
                                    result.loading
                                }
                                onClick={() => setPage(page + 1)}
                            >
                                Trang sau
                            </PageButton>
                        </nav>
                    )}
                </>
            )}
        </section>
    );
}

function Summary({
    summary,
    rating,
    onRating,
}: {
    summary: ProductReviewPage['summary'];
    rating: number | null;
    onRating: (rating: number | null) => void;
}) {
    const average = Number(summary.average);

    return (
        <div className="grid gap-5 rounded-lg bg-kala-page p-4 sm:grid-cols-[180px_minmax(0,1fr)]">
            <div className="flex flex-col items-center justify-center gap-1 text-center">
                <p className="text-4xl font-bold text-kala-navy">
                    {summary.count > 0 ? average.toFixed(1) : '0'}
                    <span className="text-base font-medium text-kala-muted">
                        /5
                    </span>
                </p>
                <StarRating value={average} starClassName="size-5" />
                <p className="text-sm text-kala-muted">
                    {formatNumber(summary.count)} đánh giá
                </p>
            </div>
            <ul className="space-y-1.5">
                {summary.distribution.map((row) => {
                    const percent =
                        summary.count === 0
                            ? 0
                            : Math.round((row.count / summary.count) * 100);

                    return (
                        <li key={row.rating}>
                            <button
                                type="button"
                                aria-pressed={rating === row.rating}
                                disabled={row.count === 0}
                                onClick={() =>
                                    onRating(
                                        rating === row.rating
                                            ? null
                                            : row.rating,
                                    )
                                }
                                className="flex w-full items-center gap-3 rounded px-1 py-0.5 text-sm outline-none hover:bg-white focus-visible:ring-2 focus-visible:ring-kala-blue disabled:cursor-default disabled:hover:bg-transparent"
                            >
                                <span className="w-12 shrink-0 text-left text-kala-navy">
                                    {row.rating} sao
                                </span>
                                <span className="h-2 flex-1 overflow-hidden rounded-full bg-kala-field-border/60">
                                    <span
                                        className="block h-full rounded-full bg-amber-400"
                                        style={{ width: `${percent}%` }}
                                    />
                                </span>
                                <span className="w-10 shrink-0 text-right text-kala-muted">
                                    {percent}%
                                </span>
                            </button>
                        </li>
                    );
                })}
            </ul>
        </div>
    );
}

function ReviewItem({
    review,
    liked,
    likes,
    saving,
    canLike,
    signedIn,
    onLike,
}: {
    review: ProductReview;
    liked: boolean | undefined;
    likes: number;
    saving: boolean;
    canLike: boolean;
    signedIn: boolean;
    onLike: () => void;
}) {
    const likeClass = cn(
        'inline-flex items-center gap-1.5 rounded-full border px-3 py-1 text-xs outline-none focus-visible:ring-2 focus-visible:ring-kala-blue',
        liked
            ? 'border-kala-blue bg-kala-panel text-kala-blue'
            : 'border-kala-field-border text-kala-muted hover:text-kala-blue',
    );
    const likeLabel = (
        <>
            <ThumbsUp
                aria-hidden="true"
                className={cn('size-3.5', liked && 'fill-current')}
            />
            Hữu ích{likes > 0 ? ` (${formatNumber(likes)})` : ''}
        </>
    );

    return (
        <li className="flex gap-3 py-4">
            <span
                aria-hidden="true"
                className="grid size-9 shrink-0 place-items-center rounded-full bg-kala-panel text-sm font-semibold text-kala-blue"
            >
                {review.author.charAt(0).toUpperCase()}
            </span>
            <div className="min-w-0 flex-1 space-y-2">
                <div>
                    <p className="text-sm font-medium text-kala-navy">
                        {review.author}
                    </p>
                    <StarRating
                        value={review.rating}
                        starClassName="size-3.5"
                    />
                    <p className="text-xs text-kala-muted">
                        {formatDateTime(review.createdAt)}
                        {review.variant && ` · Phân loại: ${review.variant}`}
                    </p>
                </div>
                {review.content && (
                    <p className="text-sm leading-6 break-words whitespace-pre-line text-kala-navy">
                        {review.content}
                    </p>
                )}
                {review.reply && (
                    <div className="space-y-1 rounded-lg bg-kala-page p-3 text-sm">
                        <p className="flex items-center gap-1.5 font-medium text-kala-navy">
                            <Store className="size-4" aria-hidden="true" />
                            Phản hồi của {review.reply.shopName ?? 'người bán'}
                        </p>
                        <p className="leading-6 break-words whitespace-pre-line text-kala-navy">
                            {review.reply.content}
                        </p>
                    </div>
                )}
                {canLike ? (
                    <button
                        type="button"
                        aria-pressed={liked}
                        disabled={liked === undefined || saving}
                        onClick={onLike}
                        className={cn(likeClass, 'disabled:opacity-60')}
                    >
                        {likeLabel}
                    </button>
                ) : signedIn ? (
                    <span
                        className={likeClass}
                        title="Chỉ tài khoản khách hàng mới bình chọn được"
                    >
                        {likeLabel}
                    </span>
                ) : (
                    <Link
                        href={login()}
                        className={likeClass}
                        title="Đăng nhập để bình chọn đánh giá hữu ích"
                    >
                        {likeLabel}
                    </Link>
                )}
            </div>
        </li>
    );
}

function FilterChip({
    active,
    onClick,
    children,
}: {
    active: boolean;
    onClick: () => void;
    children: ReactNode;
}) {
    return (
        <button
            type="button"
            aria-pressed={active}
            onClick={onClick}
            className={cn(
                'rounded-full border px-3 py-1 text-sm outline-none focus-visible:ring-2 focus-visible:ring-kala-blue',
                active
                    ? 'border-kala-blue bg-kala-panel font-medium text-kala-blue'
                    : 'border-kala-field-border text-kala-navy hover:border-kala-blue',
            )}
        >
            {children}
        </button>
    );
}

function PageButton({
    disabled,
    onClick,
    children,
}: {
    disabled: boolean;
    onClick: () => void;
    children: ReactNode;
}) {
    return (
        <button
            type="button"
            disabled={disabled}
            onClick={onClick}
            className="rounded-full border border-kala-field-border px-3 py-1.5 text-kala-navy outline-none hover:border-kala-blue focus-visible:ring-2 focus-visible:ring-kala-blue disabled:opacity-50"
        >
            {children}
        </button>
    );
}

function ReviewsSkeleton() {
    return (
        <div aria-hidden className="space-y-4">
            <Skeleton className="h-32 w-full rounded-lg" />
            {[1, 2].map((row) => (
                <div key={row} className="flex gap-3">
                    <Skeleton className="size-9 rounded-full" />
                    <div className="flex-1 space-y-2">
                        <Skeleton className="h-4 w-32" />
                        <Skeleton className="h-4 w-full" />
                    </div>
                </div>
            ))}
        </div>
    );
}
