/**
 * Trạng thái trang tìm kiếm /search (SCRUM-76), nằm hoàn toàn trên URL.
 *
 * Tên tham số trên URL trùng tên tham số của GET /api/public/products (SearchProductsRequest, camelCase),
 * nên chuyển qua lại không cần ánh xạ. Giá trị mặc định (sort=relevance, page=1) không ghi lên URL.
 */

export const SORT_OPTIONS = [
    { value: 'relevance', label: 'Liên quan nhất' },
    { value: 'newest', label: 'Mới nhất' },
    { value: 'price_asc', label: 'Giá thấp đến cao' },
    { value: 'price_desc', label: 'Giá cao đến thấp' },
    { value: 'name_asc', label: 'Tên A–Z' },
    { value: 'name_desc', label: 'Tên Z–A' },
    { value: 'rating_desc', label: 'Đánh giá cao nhất' },
    { value: 'best_selling', label: 'Bán chạy nhất' },
] as const;

export type SortValue = (typeof SORT_OPTIONS)[number]['value'];

export const DEFAULT_SORT: SortValue = 'relevance';

/** Mức sao của bộ lọc đánh giá (ratingMin). */
export const RATING_OPTIONS = [4, 3, 2] as const;

/** Giới hạn của backend: q tối đa 100 ký tự. */
const MAX_KEYWORD = 100;

export type SearchState = {
    q: string;
    category: string;
    brands: string[];
    shop: string;
    shopProvince: string;
    priceMin: number | null;
    priceMax: number | null;
    ratingMin: number | null;
    inStock: boolean;
    featured: boolean;
    sort: SortValue;
    page: number;
};

export const EMPTY_FILTERS = {
    category: '',
    brands: [] as string[],
    shop: '',
    shopProvince: '',
    priceMin: null,
    priceMax: null,
    ratingMin: null,
    inStock: false,
    featured: false,
} satisfies Partial<SearchState>;

const text = (params: URLSearchParams, key: string) =>
    (params.get(key) ?? '').trim();

/** Số nguyên không âm; giá trị khác (chữ, số âm, số lẻ) bị bỏ qua. */
function wholeNumber(value: string): number | null {
    return /^\d{1,16}$/.test(value) ? Number(value) : null;
}

const isTrue = (value: string) => value === '1' || value === 'true';

/** Đọc trạng thái từ URL; giá trị lạ hoặc sai về mặc định để trang không vỡ. */
export function parseSearch(url: string): SearchState {
    const params = new URL(url, 'http://localhost').searchParams;
    const sort = text(params, 'sort');
    const page = wholeNumber(text(params, 'page'));
    const rating = Number(text(params, 'ratingMin'));

    return {
        q: text(params, 'q').slice(0, MAX_KEYWORD),
        category: text(params, 'category'),
        brands: [
            ...new Set(
                text(params, 'brand')
                    .split(',')
                    .map((brand) => brand.trim())
                    .filter(Boolean),
            ),
        ],
        shop: text(params, 'shop'),
        shopProvince: text(params, 'shopProvince'),
        priceMin: wholeNumber(text(params, 'priceMin')),
        priceMax: wholeNumber(text(params, 'priceMax')),
        ratingMin:
            text(params, 'ratingMin') !== '' && rating >= 0 && rating <= 5
                ? rating
                : null,
        inStock: isTrue(text(params, 'inStock')),
        featured: isTrue(text(params, 'featured')),
        sort: SORT_OPTIONS.some((option) => option.value === sort)
            ? (sort as SortValue)
            : DEFAULT_SORT,
        page: page !== null && page >= 1 ? page : 1,
    };
}

/** Chỉ các tham số có giá trị; dùng chung cho URL trang và URL API. */
export function searchParams(state: SearchState): URLSearchParams {
    const params = new URLSearchParams();
    const set = (key: string, value: string | number | null | boolean) => {
        if (value !== null && value !== '' && value !== false) {
            params.set(key, value === true ? '1' : String(value));
        }
    };

    set('q', state.q);
    set('category', state.category);
    set('brand', state.brands.join(','));
    set('shop', state.shop);
    set('shopProvince', state.shopProvince);
    set('priceMin', state.priceMin);
    set('priceMax', state.priceMax);
    set('ratingMin', state.ratingMin);
    set('inStock', state.inStock);
    set('featured', state.featured);
    set('sort', state.sort === DEFAULT_SORT ? null : state.sort);
    set('page', state.page > 1 ? state.page : null);

    return params;
}

export function withQuery(path: string, params: URLSearchParams): string {
    const query = params.toString();

    return query ? `${path}?${query}` : path;
}

/** Số bộ lọc đang bật (không tính từ khóa và sắp xếp), cho nút "Bộ lọc" trên mobile. */
export function activeFilterCount(state: SearchState): number {
    return (
        [
            state.category,
            state.shop,
            state.shopProvince,
            state.priceMin !== null || state.priceMax !== null,
            state.ratingMin !== null,
            state.inStock,
            state.featured,
        ].filter(Boolean).length + state.brands.length
    );
}

/** Danh sách số trang có dấu "…": 1 … 4 5 6 … 20. */
export function pageItems(current: number, last: number): (number | '…')[] {
    if (last <= 7) {
        return Array.from({ length: last }, (_, i) => i + 1);
    }
    const middle = [current - 1, current, current + 1].filter(
        (page) => page > 1 && page < last,
    );
    const items: (number | '…')[] = [1];
    if (middle[0] > 2) {
        items.push('…');
    }
    items.push(...middle);
    if (middle.at(-1)! < last - 1) {
        items.push('…');
    }
    items.push(last);

    return items;
}
