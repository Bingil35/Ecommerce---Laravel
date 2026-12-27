import { Head, Link } from '@inertiajs/react';
import { ChevronRight, History, Trash2 } from 'lucide-react';
import { useEffect, useState } from 'react';
import { toast } from 'sonner';
import { LoadError } from '@/components/storefront/load-error';
import { ConfirmClearHistoryDialog } from '@/components/storefront/recently-viewed/confirm-clear-history-dialog';
import { RecentlyViewedEmptyState } from '@/components/storefront/recently-viewed/recently-viewed-empty-state';
import {
    RecentlyViewedRow,
    RecentlyViewedRowSkeleton,
} from '@/components/storefront/recently-viewed/recently-viewed-row';
import { RecentlyViewedToolbar } from '@/components/storefront/recently-viewed/recently-viewed-toolbar';
import {
    ROW_LIST,
    TimelineGroup,
} from '@/components/storefront/recently-viewed/timeline-group';
import { StorefrontShell } from '@/components/storefront/storefront-shell';
import { useRecentlyViewed } from '@/hooks/use-recently-viewed';
import { errorMessage } from '@/lib/cart-api';
import {
    dayHeading,
    formatDate,
    groupByDay,
    isTimeSort,
    RECENTLY_VIEWED_LIMIT,
} from '@/lib/recently-viewed-api';
import type { RecentlyViewedItem } from '@/lib/recently-viewed-api';
import { formatNumber } from '@/lib/storefront';
import { cn } from '@/lib/utils';
import { useWishlistStatuses } from '@/lib/wishlist-status';
import { home } from '@/routes';

/** Trang "Sản phẩm đã xem" (SCRUM-88): lịch sử xem dạng timeline theo ngày. */
export default function RecentlyViewedPage() {
    const history = useRecentlyViewed();
    const { query, items, total, error } = history;
    const [confirmOpen, setConfirmOpen] = useState(false);
    const [clearing, setClearing] = useState(false);
    const now = useNow();
    const isWishlisted = useWishlistStatuses(
        items?.map((item) => item.id) ?? [],
    );

    const remove = (item: RecentlyViewedItem) => {
        history.remove(item).then(
            () => toast('Đã xóa khỏi lịch sử', { description: item.name }),
            (reason: unknown) => toast.error(errorMessage(reason)),
        );
    };

    const confirmClear = async () => {
        setClearing(true);
        try {
            await history.clearAll();
            setConfirmOpen(false);
            toast.success('Đã xóa toàn bộ lịch sử đã xem.');
        } catch (reason) {
            toast.error(errorMessage(reason));
        } finally {
            setClearing(false);
        }
    };

    const renderRow = (item: RecentlyViewedItem) => (
        <RecentlyViewedRow
            key={item.id}
            item={item}
            now={now}
            wishlisted={isWishlisted(item.id)}
            onRemove={remove}
        />
    );

    const renderList = (list: RecentlyViewedItem[]) => {
        if (!isTimeSort(query.sort)) {
            return <ul className={ROW_LIST}>{list.map(renderRow)}</ul>;
        }
        const groups = groupByDay(list);

        return groups.map((group, index) => {
            const heading = dayHeading(group.date, now);
            const count = `${formatNumber(group.items.length)} sản phẩm`;

            return (
                <TimelineGroup
                    key={group.key}
                    heading={heading}
                    // Hôm nay/Hôm qua kèm ngày cụ thể; ngày khác đã có ngày ở tiêu đề.
                    subheading={
                        heading === formatDate(group.date)
                            ? count
                            : `${formatDate(group.date)} · ${count}`
                    }
                    last={index === groups.length - 1}
                >
                    {group.items.map(renderRow)}
                </TimelineGroup>
            );
        });
    };

    return (
        <StorefrontShell>
            <Head title="Sản phẩm đã xem" />
            <div className="mx-auto max-w-[1000px] space-y-5">
                <nav aria-label="Breadcrumb">
                    <ol className="flex items-center gap-1.5 text-[13px]">
                        <li>
                            <Link
                                href={home()}
                                className="text-kala-muted outline-none hover:text-kala-blue focus-visible:underline"
                            >
                                Trang chủ
                            </Link>
                        </li>
                        <li aria-hidden>
                            <ChevronRight className="size-3.5 text-kala-muted" />
                        </li>
                        <li
                            aria-current="page"
                            className="font-medium text-kala-navy"
                        >
                            Sản phẩm đã xem
                        </li>
                    </ol>
                </nav>

                <div className="flex flex-wrap items-start justify-between gap-3">
                    <div>
                        <h1 className="flex items-center gap-2 text-[26px] leading-tight font-bold text-kala-navy">
                            <History
                                aria-hidden
                                className="size-7 text-kala-blue"
                            />
                            Sản phẩm đã xem
                        </h1>
                        <p
                            className="mt-1 text-sm text-kala-muted"
                            aria-live="polite"
                        >
                            {formatNumber(total)} sản phẩm · Lưu tối đa{' '}
                            {RECENTLY_VIEWED_LIMIT} sản phẩm xem gần nhất
                        </p>
                    </div>
                    {total > 0 && (
                        <button
                            type="button"
                            onClick={() => setConfirmOpen(true)}
                            className="inline-flex h-9 items-center gap-1.5 rounded-full border border-rose-200 bg-rose-50 px-4 text-sm font-medium text-[#C4223C] outline-none hover:bg-rose-100 focus-visible:ring-2 focus-visible:ring-rose-300"
                        >
                            <Trash2 aria-hidden className="size-4" />
                            Xóa lịch sử
                        </button>
                    )}
                </div>

                {(total > 0 || query.q !== '') && (
                    <RecentlyViewedToolbar
                        query={query}
                        onChange={history.update}
                    />
                )}

                <div
                    aria-label="Danh sách sản phẩm đã xem"
                    aria-busy={history.loading}
                    role="region"
                >
                    {error !== null ? (
                        <LoadError
                            message="Không thể tải lịch sử đã xem. Vui lòng thử lại."
                            onRetry={history.retry}
                        />
                    ) : items === null ||
                      (items.length === 0 && history.loading) ? (
                        <ul className={ROW_LIST}>
                            {Array.from({ length: 5 }, (_, i) => (
                                <RecentlyViewedRowSkeleton key={i} />
                            ))}
                        </ul>
                    ) : items.length === 0 ? (
                        <RecentlyViewedEmptyState
                            kind={
                                total === 0 && query.q === ''
                                    ? 'empty'
                                    : 'no-match'
                            }
                            onClearSearch={history.clearSearch}
                        />
                    ) : (
                        <div
                            className={cn(
                                'transition-opacity',
                                history.stale && 'opacity-60',
                            )}
                        >
                            {renderList(items)}
                        </div>
                    )}
                </div>
            </div>

            <ConfirmClearHistoryDialog
                open={confirmOpen}
                onOpenChange={setConfirmOpen}
                onConfirm={confirmClear}
                busy={clearing}
            />
        </StorefrontShell>
    );
}

/** Thời điểm hiện tại, cập nhật mỗi phút để dòng "X phút trước" và nhóm "Hôm nay" luôn đúng. */
function useNow(): Date {
    const [now, setNow] = useState(() => new Date());
    useEffect(() => {
        const timer = window.setInterval(() => setNow(new Date()), 60_000);

        return () => window.clearInterval(timer);
    }, []);

    return now;
}
