import { router, usePage } from '@inertiajs/react';
import { useEffect, useState } from 'react';
import { usePublicApi } from '@/hooks/use-public-api';
import { redirectToExpiredLogin } from '@/lib/api-form';
import { isSessionExpired } from '@/lib/auth-form';
import { withQuery } from '@/lib/product-search';
import { clearWishlistStatuses } from '@/lib/wishlist-status';
import {
    clearWishlist,
    parseWishlistQuery,
    refreshWishlistCount,
    wishlistListUrl,
    wishlistParams,
} from '@/lib/wishlist-api';
import type {
    WishlistItem,
    WishlistPage,
    WishlistQuery,
} from '@/lib/wishlist-api';
import { wishlist } from '@/routes';

/**
 * Dữ liệu trang yêu thích: tham số đọc từ URL (q, sort, categoryId, bộ lọc, page) để Back/F5 giữ trạng thái;
 * danh sách tải qua usePublicApi (tự hủy request cũ bằng AbortController khi tham số đổi).
 *
 * Bỏ yêu thích được gỡ ngay khỏi lưới và trừ vào các số đếm (lạc quan); lần tải sau thay thế hoàn toàn.
 */
export function useWishlist() {
    const query = parseWishlistQuery(usePage().url);
    const list = usePublicApi<WishlistPage>(wishlistListUrl(query));
    // Mục vừa bỏ, gắn với lần tải đang hiện: dữ liệu mới về thì tự hết hiệu lực, không cần effect để xóa.
    const [removed, setRemoved] = useState<{
        page: WishlistPage | null;
        items: WishlistItem[];
    }>({ page: null, items: [] });
    const [cleared, setCleared] = useState<WishlistPage | null>(null);

    const loaded = list.data ?? (list.loading ? list.previousData : null);
    const removedItems =
        removed.page === loaded && loaded !== null ? removed.items : [];
    const data =
        loaded === null
            ? null
            : applyRemoved(loaded, removedItems, cleared === loaded);

    // Phiên hết hạn trong lúc ở trang: về trang đăng nhập như các API khác.
    const expired =
        list.error !== null && isSessionExpired(list.error.status ?? 0);
    useEffect(() => {
        if (expired) {
            redirectToExpiredLogin();
        }
    }, [expired]);

    // Trang quá lớn (URL sửa tay hoặc vừa bỏ bớt): chuyển về trang cuối, không thêm lịch sử.
    const overflow =
        list.data !== null &&
        list.data.items.length === 0 &&
        list.data.pagination.total > 0 &&
        query.page > list.data.pagination.lastPage
            ? list.data.pagination.lastPage
            : null;
    useEffect(() => {
        if (overflow !== null) {
            go(
                { ...parseWishlistQuery(window.location.href), page: overflow },
                'replace',
            );
        }
    }, [overflow]);

    /** Đổi tìm kiếm/sắp xếp/danh mục/bộ lọc: về trang 1. */
    const update = (patch: Partial<Omit<WishlistQuery, 'page'>>) =>
        go({ ...query, ...patch, page: 1 });

    const goToPage = (page: number) => go({ ...query, page });

    const clearFilters = () =>
        go({
            ...query,
            q: '',
            categoryId: null,
            priceFrom: '',
            priceTo: '',
            inStock: false,
            page: 1,
        });

    /** Gỡ ngay card vừa bỏ; trang hết card mà vẫn còn mục ở trang khác thì tải lại. */
    const markRemoved = (item: WishlistItem) => {
        if (loaded === null) {
            return;
        }
        const items = [...removedItems, item];
        setRemoved({ page: loaded, items });
        const left = loaded.items.length - items.length;
        if (left <= 0 && loaded.pagination.total - items.length > 0) {
            list.retry();
        }
    };

    /** DELETE /api/customer/wishlist rồi hiện trạng thái rỗng ngay; lỗi thì ném cho trang báo toast. */
    const clearAll = async () => {
        await clearWishlist();
        clearWishlistStatuses();
        setCleared(loaded);
        refreshWishlistCount();
        if (query.page > 1 || hasCriteria(query)) {
            go(
                {
                    ...query,
                    q: '',
                    categoryId: null,
                    priceFrom: '',
                    priceTo: '',
                    inStock: false,
                    page: 1,
                },
                'replace',
            );
        } else {
            list.retry();
        }
    };

    return {
        query,
        data,
        loading: list.loading,
        /** Đang tải lại với dữ liệu cũ vẫn hiện (làm mờ lưới). */
        stale: list.loading && data !== null,
        error: expired ? null : list.error,
        retry: list.retry,
        update,
        goToPage,
        clearFilters,
        markRemoved,
        clearAll,
    };
}

/** Có tìm kiếm, danh mục hay bộ lọc nào đang bật (dùng để phân biệt "chưa có gì" với "không khớp"). */
export function hasCriteria(query: WishlistQuery): boolean {
    return (
        query.q.trim() !== '' ||
        query.categoryId !== null ||
        query.priceFrom !== '' ||
        query.priceTo !== '' ||
        query.inStock
    );
}

function go(next: WishlistQuery, mode: 'push' | 'replace' = 'push') {
    router[mode]({
        url: withQuery(wishlist.url(), wishlistParams(next)),
        preserveScroll: true,
        preserveState: true,
    });
}

/** Trừ các mục vừa bỏ khỏi danh sách, tổng, tab "Tất cả" và tab danh mục của chúng. */
function applyRemoved(
    page: WishlistPage,
    removed: WishlistItem[],
    cleared: boolean,
): WishlistPage {
    if (cleared) {
        return {
            items: [],
            pagination: { ...page.pagination, total: 0, lastPage: 1, page: 1 },
            meta: { categories: [], totalAll: 0 },
        };
    }
    if (removed.length === 0) {
        return page;
    }
    const ids = new Set(removed.map((item) => item.id));
    const byCategory = new Map<string, number>();
    for (const item of removed) {
        if (item.category) {
            byCategory.set(
                item.category.id,
                (byCategory.get(item.category.id) ?? 0) + 1,
            );
        }
    }

    return {
        items: page.items.filter((item) => !ids.has(item.id)),
        pagination: {
            ...page.pagination,
            total: Math.max(0, page.pagination.total - removed.length),
        },
        meta: {
            totalAll: Math.max(0, page.meta.totalAll - removed.length),
            categories: page.meta.categories
                .map((category) => ({
                    ...category,
                    count: category.count - (byCategory.get(category.id) ?? 0),
                }))
                .filter((category) => category.count > 0),
        },
    };
}
