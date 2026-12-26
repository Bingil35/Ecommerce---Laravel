import { router } from '@inertiajs/react';
import { cartRequest } from '@/lib/cart-api';
import { withQuery } from '@/lib/product-search';
import { clear, index, status } from '@/routes/api/customer/wishlist';
import { destroy, store } from '@/routes/api/customer/wishlist/items';
import type { PublicPage, PublicProduct } from '@/types';

/** Một mục của GET /api/customer/wishlist: card sản phẩm của storefront kèm priceMax và addedAt. */
export type WishlistItem = PublicProduct & {
    /** Giá cao nhất khi các biến thể khác giá, ngược lại null. */
    priceMax: string | null;
    addedAt: string | null;
};

export type WishlistCategory = {
    id: string;
    name: string;
    slug: string;
    count: number;
};

/** meta tính trên toàn bộ wishlist (không áp bộ lọc): cho các tab danh mục và tab "Tất cả". */
export type WishlistPage = PublicPage<WishlistItem> & {
    meta: { categories: WishlistCategory[]; totalAll: number };
};

export const WISHLIST_SORTS = [
    { value: 'newest', label: 'Mới thêm gần đây' },
    { value: 'oldest', label: 'Cũ nhất' },
    { value: 'price_asc', label: 'Giá thấp đến cao' },
    { value: 'price_desc', label: 'Giá cao đến thấp' },
    { value: 'rating_desc', label: 'Đánh giá cao nhất' },
] as const;

export type WishlistSort = (typeof WISHLIST_SORTS)[number]['value'];

/** Tham số của danh sách, khớp ListWishlistRequest (camelCase). Chuỗi rỗng/null nghĩa là không lọc. */
export type WishlistQuery = {
    q: string;
    sort: WishlistSort;
    categoryId: string | null;
    priceFrom: string;
    priceTo: string;
    inStock: boolean;
    page: number;
};

export const DEFAULT_WISHLIST_QUERY: WishlistQuery = {
    q: '',
    sort: 'newest',
    categoryId: null,
    priceFrom: '',
    priceTo: '',
    inStock: false,
    page: 1,
};

/** perPage gửi lên API: chia hết cho 5/4/2 cột của lưới. */
export const WISHLIST_PER_PAGE = 20;

/**
 * Đọc tham số từ URL (Back/F5 giữ trạng thái); giá trị lạ thì về mặc định. Chỉ cần query string nên
 * dùng base cố định thay cho window.location, để chạy được cả khi render trên máy chủ (SSR).
 */
export function parseWishlistQuery(url: string): WishlistQuery {
    const params = new URL(url, 'http://localhost').searchParams;
    const sort = params.get('sort');
    const page = Number(params.get('page'));
    const price = (key: string) => normalizePrice(params.get(key) ?? '') ?? '';
    const categoryId = params.get('categoryId');

    return {
        q: params.get('q')?.slice(0, 100) ?? '',
        sort: WISHLIST_SORTS.some((option) => option.value === sort)
            ? (sort as WishlistSort)
            : DEFAULT_WISHLIST_QUERY.sort,
        categoryId:
            categoryId && /^[0-9a-f-]{36}$/i.test(categoryId)
                ? categoryId.toLowerCase()
                : null,
        priceFrom: price('priceFrom'),
        priceTo: price('priceTo'),
        inStock: params.get('inStock') === '1',
        page: Number.isInteger(page) && page > 1 ? page : 1,
    };
}

/**
 * Chuẩn hóa giá người dùng nhập về dạng thập phân thường mà URL và API dùng: '199500' giữ nguyên,
 * '1e5' thành '100000', chuỗi rỗng là không lọc. Trả về null khi không phải một giá hợp lệ (âm, không
 * phải số, hoặc quá lớn để viết không cần số mũ), để nơi gọi báo lỗi thay vì âm thầm bỏ.
 */
export function normalizePrice(input: string): string | null {
    const value = input.trim();
    if (value === '' || /^\d+(\.\d+)?$/.test(value)) {
        return value;
    }
    // Chỉ nhận số thập phân có thể kèm số mũ (như ô số của trình duyệt), không nhận '0x10' hay '-1'.
    if (!/^(\d+\.?\d*|\.\d+)e[+-]?\d+$/i.test(value)) {
        return null;
    }
    const number = Number(value);
    if (!Number.isFinite(number)) {
        return null;
    }
    const plain = String(number);

    return /^\d+(\.\d+)?$/.test(plain) ? plain : null;
}

/** Query string của trang (forApi = false) hoặc của API; bỏ các giá trị mặc định cho URL gọn. */
export function wishlistParams(
    query: WishlistQuery,
    { forApi = false }: { forApi?: boolean } = {},
): URLSearchParams {
    const params = new URLSearchParams();
    const q = query.q.trim();
    if (q !== '') {
        params.set('q', q);
    }
    if (query.sort !== DEFAULT_WISHLIST_QUERY.sort) {
        params.set('sort', query.sort);
    }
    if (query.categoryId) {
        params.set('categoryId', query.categoryId);
    }
    if (query.priceFrom !== '') {
        params.set('priceFrom', query.priceFrom);
    }
    if (query.priceTo !== '') {
        params.set('priceTo', query.priceTo);
    }
    if (query.inStock) {
        params.set('inStock', '1');
    }
    if (query.page > 1) {
        params.set('page', String(query.page));
    }
    if (forApi) {
        params.set('perPage', String(WISHLIST_PER_PAGE));
    }

    return params;
}

export function wishlistListUrl(query: WishlistQuery): string {
    return withQuery(index.url(), wishlistParams(query, { forApi: true }));
}

/** Số bộ lọc trong popover "Bộ lọc" đang bật (khoảng giá tính là một). */
export function activeWishlistFilters(query: WishlistQuery): number {
    return (
        (query.priceFrom !== '' || query.priceTo !== '' ? 1 : 0) +
        (query.inStock ? 1 : 0)
    );
}

/** PUT idempotent: true khi vừa thêm, false khi đã có sẵn. */
export async function addToWishlist(productId: string): Promise<void> {
    await cartRequest(store.url(productId), 'PUT');
}

/** DELETE idempotent: luôn thành công kể cả khi sản phẩm không có trong danh sách. */
export async function removeFromWishlist(productId: string): Promise<void> {
    await cartRequest(destroy.url(productId), 'DELETE');
}

export async function clearWishlist(): Promise<void> {
    await cartRequest(clear.url(), 'DELETE');
}

/** Trạng thái yêu thích của nhiều sản phẩm (tối đa 50 id), theo id chữ thường. */
export function getWishlistStatus(
    productIds: string[],
): Promise<Record<string, boolean>> {
    return cartRequest(status.url({ query: { productIds } }), 'GET');
}

/** Tải lại riêng số trên icon tim ở header (shared prop wishlistCount), không đổi trang. */
export function refreshWishlistCount(): void {
    router.reload({ only: ['wishlistCount'], async: true });
}
