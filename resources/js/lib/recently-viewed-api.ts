import { router } from '@inertiajs/react';
import { cartRequest, csrfToken } from '@/lib/cart-api';
import { withQuery } from '@/lib/product-search';
import {
    clear,
    destroy,
    index,
    store,
} from '@/routes/api/customer/recently-viewed';
import { store as storeCartItem } from '@/routes/api/customer/cart/items';
import type { PublicProduct } from '@/types';

/**
 * Một mục của GET /api/customer/recently-viewed: card sản phẩm của storefront kèm thời điểm xem và
 * thông tin biến thể để thêm vào giỏ ngay trên trang.
 */
export type RecentlyViewedItem = PublicProduct & {
    /** Giá cao nhất khi các biến thể khác giá, ngược lại null. */
    priceMax: string | null;
    /** ISO 8601, ví dụ "2026-12-21T10:01:10+00:00". */
    viewedAt: string | null;
    /** Số biến thể đang bán. */
    variantsCount: number;
    /** Id biến thể khi sản phẩm chỉ có đúng một biến thể đang bán, ngược lại null. */
    defaultVariantId: string | null;
};

export const RECENTLY_VIEWED_SORTS = [
    { value: 'viewed_desc', label: 'Xem gần đây' },
    { value: 'viewed_asc', label: 'Xem lâu nhất' },
    { value: 'price_asc', label: 'Giá thấp đến cao' },
    { value: 'price_desc', label: 'Giá cao đến thấp' },
] as const;

export type RecentlyViewedSort =
    (typeof RECENTLY_VIEWED_SORTS)[number]['value'];

export type RecentlyViewedQuery = {
    q: string;
    sort: RecentlyViewedSort;
};

export const DEFAULT_RECENTLY_VIEWED_QUERY: RecentlyViewedQuery = {
    q: '',
    sort: 'viewed_desc',
};

/** Máy chủ giữ tối đa 50 sản phẩm cho mỗi tài khoản, nên một lần tải 50 mục là toàn bộ lịch sử. */
export const RECENTLY_VIEWED_LIMIT = 50;

/** Sắp theo thời điểm xem thì chia nhóm theo ngày (timeline); sắp theo giá thì hiện danh sách phẳng. */
export function isTimeSort(sort: RecentlyViewedSort): boolean {
    return sort === 'viewed_desc' || sort === 'viewed_asc';
}

/** Đọc q/sort từ URL (Back/F5 giữ trạng thái); giá trị lạ thì về mặc định. */
export function parseRecentlyViewedQuery(url: string): RecentlyViewedQuery {
    const params = new URL(url, 'http://localhost').searchParams;
    const sort = params.get('sort');

    return {
        q: params.get('q')?.slice(0, 100) ?? '',
        sort: RECENTLY_VIEWED_SORTS.some((option) => option.value === sort)
            ? (sort as RecentlyViewedSort)
            : DEFAULT_RECENTLY_VIEWED_QUERY.sort,
    };
}

/** Query string của trang; bỏ các giá trị mặc định cho URL gọn. */
export function recentlyViewedParams(
    query: RecentlyViewedQuery,
): URLSearchParams {
    const params = new URLSearchParams();
    const q = query.q.trim();
    if (q !== '') {
        params.set('q', q);
    }
    if (query.sort !== DEFAULT_RECENTLY_VIEWED_QUERY.sort) {
        params.set('sort', query.sort);
    }

    return params;
}

export function recentlyViewedListUrl(query: RecentlyViewedQuery): string {
    const params = recentlyViewedParams(query);
    params.set('limit', String(RECENTLY_VIEWED_LIMIT));

    return withQuery(index.url(), params);
}

/**
 * Ghi nhận lượt xem sản phẩm (trang chi tiết gọi khi mở). Không dùng cartRequest: phiên hết hạn ở đây
 * không được chuyển người đang xem sang trang đăng nhập, nên chỉ trả lỗi cho nơi gọi tự bỏ qua.
 */
export async function recordProductView(productId: string): Promise<void> {
    const response = await fetch(store.url(), {
        method: 'POST',
        credentials: 'same-origin',
        headers: {
            Accept: 'application/json',
            'Content-Type': 'application/json',
            'X-XSRF-TOKEN': csrfToken(),
        },
        body: JSON.stringify({ productId }),
    });
    if (!response.ok) {
        throw new Error(`HTTP ${response.status}`);
    }
}

/** DELETE idempotent: luôn thành công kể cả khi sản phẩm không còn trong lịch sử. */
export async function removeRecentlyViewed(productId: string): Promise<void> {
    await cartRequest(destroy.url(productId), 'DELETE');
}

export async function clearRecentlyViewed(): Promise<void> {
    await cartRequest(clear.url(), 'DELETE');
}

/** Thêm một biến thể (số lượng 1) vào giỏ, như nút "Thêm vào giỏ" ở trang chi tiết. */
export async function addVariantToCart(variantId: string): Promise<void> {
    await cartRequest(storeCartItem.url(), 'POST', { variantId, quantity: 1 });
}

/** Tải lại riêng prop total của trang (số sản phẩm trong lịch sử), không đổi trang. */
export function refreshRecentlyViewedTotal(onFinish?: () => void): void {
    router.reload({ only: ['total'], async: true, onFinish });
}

export type DayGroup = {
    /** yyyy-mm-dd theo giờ máy người dùng, dùng làm key. */
    key: string;
    date: Date;
    items: RecentlyViewedItem[];
};

function dayKey(date: Date): string {
    const pad = (n: number) => String(n).padStart(2, '0');

    return `${date.getFullYear()}-${pad(date.getMonth() + 1)}-${pad(date.getDate())}`;
}

/**
 * Gom các mục liên tiếp cùng ngày xem (theo giờ trình duyệt), giữ nguyên thứ tự máy chủ trả về.
 * Mục không có viewedAt bị bỏ qua (không xảy ra với dữ liệu hợp lệ).
 */
export function groupByDay(items: RecentlyViewedItem[]): DayGroup[] {
    const groups: DayGroup[] = [];
    for (const item of items) {
        if (!item.viewedAt) {
            continue;
        }
        const date = new Date(item.viewedAt);
        const key = dayKey(date);
        const last = groups.at(-1);
        if (last?.key === key) {
            last.items.push(item);
        } else {
            groups.push({ key, date, items: [item] });
        }
    }

    return groups;
}

/** "21/12/2026" */
export function formatDate(date: Date): string {
    const pad = (n: number) => String(n).padStart(2, '0');

    return `${pad(date.getDate())}/${pad(date.getMonth() + 1)}/${date.getFullYear()}`;
}

/** "Hôm nay", "Hôm qua" hoặc "18/12/2026". */
export function dayHeading(date: Date, now: Date): string {
    const yesterday = new Date(now);
    yesterday.setDate(now.getDate() - 1);
    if (dayKey(date) === dayKey(now)) {
        return 'Hôm nay';
    }
    if (dayKey(date) === dayKey(yesterday)) {
        return 'Hôm qua';
    }

    return formatDate(date);
}

/**
 * Giờ xem: hôm nay thì kèm khoảng cách ("16:37 · 5 phút trước", "Vừa xong"…), ngày khác chỉ giờ "20:15".
 */
export function formatViewedTime(viewedAt: string, now: Date): string {
    const date = new Date(viewedAt);
    const time = `${String(date.getHours()).padStart(2, '0')}:${String(date.getMinutes()).padStart(2, '0')}`;
    if (dayKey(date) !== dayKey(now)) {
        return time;
    }
    const minutes = Math.max(
        0,
        Math.floor((now.getTime() - date.getTime()) / 60_000),
    );
    const ago =
        minutes < 1
            ? 'Vừa xong'
            : minutes < 60
              ? `${minutes} phút trước`
              : `${Math.floor(minutes / 60)} giờ trước`;

    return `${time} · ${ago}`;
}
