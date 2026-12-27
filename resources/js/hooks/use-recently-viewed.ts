import { router, usePage } from '@inertiajs/react';
import { useEffect, useState } from 'react';
import { usePublicApi } from '@/hooks/use-public-api';
import { redirectToExpiredLogin } from '@/lib/api-form';
import { isSessionExpired } from '@/lib/auth-form';
import { withQuery } from '@/lib/product-search';
import {
    clearRecentlyViewed,
    parseRecentlyViewedQuery,
    recentlyViewedListUrl,
    recentlyViewedParams,
    refreshRecentlyViewedTotal,
    removeRecentlyViewed,
} from '@/lib/recently-viewed-api';
import type {
    RecentlyViewedItem,
    RecentlyViewedQuery,
} from '@/lib/recently-viewed-api';
import { recentlyViewed } from '@/routes';

/**
 * Dữ liệu trang "Sản phẩm đã xem": q/sort đọc từ URL để Back/F5 giữ trạng thái; danh sách tải qua
 * usePublicApi (tự hủy request cũ bằng AbortController khi tham số đổi). Lịch sử tối đa 50 mục nên một
 * lần tải là đủ, không phân trang.
 *
 * Xóa một mục được gỡ ngay khỏi danh sách và trừ vào tổng (lạc quan); lỗi thì hiện lại. total là prop
 * của trang (không áp tìm kiếm), tải lại riêng sau mỗi lần xóa thành công.
 */
export function useRecentlyViewed() {
    const page = usePage<{ total: number }>();
    const query = parseRecentlyViewedQuery(page.url);
    const list = usePublicApi<RecentlyViewedItem[]>(
        recentlyViewedListUrl(query),
    );
    // Id đang xóa hoặc đã xóa xong: ẩn khỏi danh sách (lần tải mới vẫn có thể chứa mục đã xóa nếu gửi trước).
    const [hiddenIds, setHiddenIds] = useState<ReadonlySet<string>>(
        () => new Set(),
    );
    // Id đã ẩn nhưng prop total chưa trừ (đang xóa, hoặc xóa xong mà total chưa tải lại).
    const [uncounted, setUncounted] = useState<ReadonlySet<string>>(
        () => new Set(),
    );
    // Lần tải đang hiện lúc bấm "Xóa lịch sử": còn hiện lần tải đó (kể cả khi đang tải lại) thì coi như rỗng.
    const [cleared, setCleared] = useState<RecentlyViewedItem[] | null>(null);

    const loaded = list.data ?? (list.loading ? list.previousData : null);
    const isCleared = loaded !== null && loaded === cleared;
    const items =
        loaded === null
            ? null
            : isCleared
              ? []
              : loaded.filter((item) => !hiddenIds.has(item.id));
    const total = isCleared
        ? 0
        : Math.max(0, page.props.total - uncounted.size);

    // Phiên hết hạn trong lúc ở trang: về trang đăng nhập như các API khác.
    const expired =
        list.error !== null && isSessionExpired(list.error.status ?? 0);
    useEffect(() => {
        if (expired) {
            redirectToExpiredLogin();
        }
    }, [expired]);

    const update = (patch: Partial<RecentlyViewedQuery>) =>
        go({ ...query, ...patch });

    const clearSearch = () => go({ ...query, q: '' });

    const without = (set: ReadonlySet<string>, id: string) => {
        const next = new Set(set);
        next.delete(id);

        return next;
    };

    /**
     * Gỡ ngay mục khỏi danh sách rồi gọi DELETE. Lỗi thì hiện lại và ném cho trang báo toast.
     * Cập nhật dạng hàm để nhiều lượt xóa cùng lúc không ghi đè nhau.
     */
    const remove = async (item: RecentlyViewedItem) => {
        setHiddenIds((previous) => new Set(previous).add(item.id));
        setUncounted((previous) => new Set(previous).add(item.id));
        try {
            await removeRecentlyViewed(item.id);
        } catch (error) {
            setHiddenIds((previous) => without(previous, item.id));
            setUncounted((previous) => without(previous, item.id));
            throw error;
        }
        refreshRecentlyViewedTotal(() =>
            setUncounted((previous) => without(previous, item.id)),
        );
    };

    /** DELETE toàn bộ rồi hiện trạng thái rỗng ngay; lỗi thì ném cho trang báo toast. */
    const clearAll = async () => {
        await clearRecentlyViewed();
        setCleared(loaded);
        // Tải lại total trước rồi mới tải lại danh sách, để khi lần tải mới (rỗng) về thì tổng đã là 0.
        refreshRecentlyViewedTotal(() => {
            setHiddenIds(new Set());
            setUncounted(new Set());
            if (query.q.trim() !== '') {
                go({ ...query, q: '' }, 'replace');
            } else {
                list.retry();
            }
        });
    };

    return {
        query,
        items,
        total,
        loading: list.loading,
        /** Đang tải lại với dữ liệu cũ vẫn hiện (làm mờ danh sách). */
        stale: list.loading && items !== null,
        error: expired ? null : list.error,
        retry: list.retry,
        update,
        clearSearch,
        remove,
        clearAll,
    };
}

function go(next: RecentlyViewedQuery, mode: 'push' | 'replace' = 'push') {
    router[mode]({
        url: withQuery(recentlyViewed.url(), recentlyViewedParams(next)),
        preserveScroll: true,
        preserveState: true,
    });
}
