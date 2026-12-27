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
 * Bỏ yêu thích được gỡ ngay khỏi lưới và trừ vào các số đếm (lạc quan), rồi tải lại trang hiện tại để
 * lấy các mục máy chủ dồn lên từ trang sau.
 */
export function useWishlist() {
    const query = parseWishlistQuery(usePage().url);
    const list = usePublicApi<WishlistPage>(wishlistListUrl(query));
    // Id các mục đã bỏ thành công. Một lần tải còn chứa mục đã bỏ (gửi trước khi DELETE xong) thì mục đó
    // được gỡ và trừ khỏi số đếm; lần tải đã không còn mục đó thì không phải trừ gì.
    const [removedIds, setRemovedIds] = useState<ReadonlySet<string>>(
        () => new Set(),
    );
    const [cleared, setCleared] = useState<WishlistPage | null>(null);

    const loaded = list.data ?? (list.loading ? list.previousData : null);
    const data =
        loaded === null
            ? null
            : applyRemoved(loaded, removedIds, cleared === loaded);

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

    /**
     * Gỡ ngay card vừa bỏ rồi tải lại trang hiện tại: máy chủ đã dồn mục của trang sau lên. Cập nhật dạng
     * hàm để hai lượt bỏ xong từ cùng một lần render không ghi đè nhau.
     */
    const markRemoved = (item: WishlistItem) => {
        setRemovedIds((previous) => new Set(previous).add(item.id));
        list.retry();
    };

    /** Hoàn tác bỏ yêu thích (đã thêm lại thành công): hiện lại card ở lần tải sau. */
    const markRestored = (item: WishlistItem) => {
        setRemovedIds((previous) => {
            const next = new Set(previous);
            next.delete(item.id);

            return next;
        });
        list.retry();
    };

    /** DELETE /api/customer/wishlist rồi hiện trạng thái rỗng ngay; lỗi thì ném cho trang báo toast. */
    const clearAll = async () => {
        await clearWishlist();
        clearWishlistStatuses();
        setRemovedIds(new Set());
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
        markRestored,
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

/** Trừ các mục đã bỏ mà lần tải này còn chứa khỏi danh sách, tổng, tab "Tất cả" và tab danh mục. */
function applyRemoved(
    page: WishlistPage,
    removedIds: ReadonlySet<string>,
    cleared: boolean,
): WishlistPage {
    if (cleared) {
        return {
            items: [],
            pagination: { ...page.pagination, total: 0, lastPage: 1, page: 1 },
            meta: { categories: [], totalAll: 0 },
        };
    }
    const removed = page.items.filter((item) => removedIds.has(item.id));
    if (removed.length === 0) {
        return page;
    }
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
        items: page.items.filter((item) => !removedIds.has(item.id)),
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
