/**
 * Trạng thái trang tìm kiếm /search (SCRUM-76), nằm hoàn toàn trên URL.
 *
 * Tên tham số trên URL trùng tên tham số của GET /api/public/products (SearchProductsRequest, camelCase),
 * nên chuyển qua lại không cần ánh xạ. Giá trị mặc định (sort=newest, page=1) không ghi lên URL trang.
 *
 * "Liên quan nhất" (sort=relevance) chưa có: backend chưa chấm điểm khớp từ khóa, relevance hiện cho
 * cùng thứ tự với "Giá thấp đến cao". Thêm lại khi backend xếp hạng theo độ khớp.
 */

export const SORT_OPTIONS = [
    { value: 'newest', label: 'Mới nhất' },
    { value: 'price_asc', label: 'Giá thấp đến cao' },
    { value: 'price_desc', label: 'Giá cao đến thấp' },
    { value: 'name_asc', label: 'Tên A–Z' },
    { value: 'name_desc', label: 'Tên Z–A' },
    { value: 'rating_desc', label: 'Đánh giá cao nhất' },
    { value: 'best_selling', label: 'Bán chạy nhất' },
] as const;

export type SortValue = (typeof SORT_OPTIONS)[number]['value'];

export const DEFAULT_SORT: SortValue = 'newest';

/** Mức sao của bộ lọc đánh giá (ratingMin). */
export const RATING_OPTIONS = [4, 3, 2] as const;

/** Giới hạn của backend: q tối đa 100 ký tự. */
const MAX_KEYWORD = 100;

export type SearchState = {
    q: string;
    /** Nhiều danh mục (OR), mỗi mục gồm cả danh mục con; URL: category=a,b. */
    categories: string[];
    brands: string[];
    shop: string;
    /** Nhiều tỉnh/thành (OR); URL: shopProvince[]=...&shopProvince[]=... vì tên có thể chứa dấu phẩy. */
    shopProvinces: string[];
    priceMin: number | null;
    priceMax: number | null;
    ratingMin: number | null;
    /** null: không lọc; true/false: chỉ còn hàng / chỉ hết hàng. */
    inStock: boolean | null;
    /** null: không lọc; true/false: chỉ nổi bật / chỉ không nổi bật. */
    featured: boolean | null;
    sort: SortValue;
    page: number;
};

export const EMPTY_FILTERS = {
    categories: [] as string[],
    brands: [] as string[],
    shop: '',
    shopProvinces: [] as string[],
    priceMin: null,
    priceMax: null,
    ratingMin: null,
    inStock: null,
    featured: null,
} satisfies Partial<SearchState>;

const PROVINCE = 'shopProvince[]';

/**
 * shopProvince, shopProvince[] và shopProvince[n]. Laravel chuẩn hóa query của URL trang (Inertia lấy
 * $request->fullUrl()) nên khi tải lại, shopProvince[]=a&shopProvince[]=b về thành shopProvince[0]=a&shopProvince[1]=b.
 */
const PROVINCE_KEY = /^shopProvince(?:\[\d*\])?$/;

/** Tỉnh/thành trên URL theo thứ tự xuất hiện, bỏ trống và trùng. */
function provinces(params: URLSearchParams): string[] {
    const values = [...params]
        .filter(([key]) => PROVINCE_KEY.test(key))
        .map(([, value]) => value.trim())
        .filter(Boolean);

    return [...new Set(values)];
}

const text = (params: URLSearchParams, key: string) =>
    (params.get(key) ?? '').trim();

/** Số nguyên không âm; giá trị khác (chữ, số âm, số lẻ) bị bỏ qua. */
function wholeNumber(value: string): number | null {
    return /^\d{1,16}$/.test(value) ? Number(value) : null;
}

/** Danh sách phân tách bằng dấu phẩy, bỏ trống và trùng. */
const list = (value: string) => [
    ...new Set(
        value
            .split(',')
            .map((item) => item.trim())
            .filter(Boolean),
    ),
];

/** Ba trạng thái như API: 1/true, 0/false, còn lại là không lọc. */
function flag(value: string): boolean | null {
    if (value === '1' || value === 'true') {
        return true;
    }

    return value === '0' || value === 'false' ? false : null;
}

/** Đọc trạng thái từ URL; giá trị lạ hoặc sai về mặc định để trang không vỡ. */
export function parseSearch(url: string): SearchState {
    const params = new URL(url, 'http://localhost').searchParams;
    const sort = text(params, 'sort');
    const page = wholeNumber(text(params, 'page'));
    const rating = Number(text(params, 'ratingMin'));

    return {
        q: text(params, 'q').slice(0, MAX_KEYWORD),
        categories: list(text(params, 'category')),
        brands: list(text(params, 'brand')),
        shop: text(params, 'shop'),
        // shopProvince=... (một giá trị, link cũ) vẫn đọc được.
        shopProvinces: provinces(params),
        priceMin: wholeNumber(text(params, 'priceMin')),
        priceMax: wholeNumber(text(params, 'priceMax')),
        ratingMin:
            text(params, 'ratingMin') !== '' && rating >= 0 && rating <= 5
                ? rating
                : null,
        inStock: flag(text(params, 'inStock')),
        featured: flag(text(params, 'featured')),
        sort: SORT_OPTIONS.some((option) => option.value === sort)
            ? (sort as SortValue)
            : DEFAULT_SORT,
        page: page !== null && page >= 1 ? page : 1,
    };
}

/**
 * Chỉ các tham số có giá trị; dùng chung cho URL trang và URL API.
 * URL trang bỏ sort mặc định; URL API (forApi) luôn gửi sort vì mặc định của API là relevance.
 */
export function searchParams(
    state: SearchState,
    { forApi = false }: { forApi?: boolean } = {},
): URLSearchParams {
    const params = new URLSearchParams();
    const set = (key: string, value: string | number | null | boolean) => {
        if (value === true || value === false) {
            params.set(key, value ? '1' : '0');
        } else if (value !== null && value !== '') {
            params.set(key, String(value));
        }
    };

    set('q', state.q);
    set('category', state.categories.join(','));
    set('brand', state.brands.join(','));
    set('shop', state.shop);
    for (const province of state.shopProvinces) {
        params.append(PROVINCE, province);
    }
    set('priceMin', state.priceMin);
    set('priceMax', state.priceMax);
    set('ratingMin', state.ratingMin);
    set('inStock', state.inStock);
    set('featured', state.featured);
    set('sort', state.sort === DEFAULT_SORT && !forApi ? null : state.sort);
    set('page', state.page > 1 ? state.page : null);

    return params;
}

const RESETS: Record<string, Partial<SearchState>> = {
    q: { q: '' },
    category: { categories: [] },
    brand: { brands: [] },
    shop: { shop: '' },
    shopProvince: { shopProvinces: [] },
    priceMin: { priceMin: null },
    priceMax: { priceMax: null },
    ratingMin: { ratingMin: null },
    inStock: { inStock: null },
    featured: { featured: null },
    sort: { sort: DEFAULT_SORT },
};

/**
 * Phần trạng thái cần bỏ khi API báo lỗi 422 ở các khóa này. Chỉ bỏ đúng điều kiện bị báo lỗi, giữ nguyên
 * các lựa chọn còn lại: "shopProvince.1" chỉ bỏ tỉnh/thành thứ hai (cùng thứ tự đã gửi lên API, xem
 * searchParams), còn lỗi ở chính "shopProvince" (ví dụ quá nhiều tỉnh/thành) mới bỏ cả nhóm.
 */
export function resetForErrors(
    state: SearchState,
    fields: string[],
): Partial<SearchState> {
    const patch: Partial<SearchState> = {};
    const badProvinces = new Set<number>();

    for (const field of fields) {
        const [name, index] = field.split('.');

        if (name === 'shopProvince' && index !== undefined) {
            badProvinces.add(Number(index));
        } else {
            Object.assign(patch, RESETS[name]);
        }
    }

    if (!('shopProvinces' in patch) && badProvinces.size > 0) {
        patch.shopProvinces = state.shopProvinces.filter(
            (_, i) => !badProvinces.has(i),
        );
    }

    return patch;
}

export function withQuery(path: string, params: URLSearchParams): string {
    const query = params.toString();

    return query ? `${path}?${query}` : path;
}

/** Số bộ lọc đang bật (không tính từ khóa và sắp xếp), cho nút "Bộ lọc" trên mobile. */
export function activeFilterCount(state: SearchState): number {
    return (
        [
            state.shop,
            state.priceMin !== null || state.priceMax !== null,
            state.ratingMin !== null,
            state.inStock !== null,
            state.featured !== null,
        ].filter(Boolean).length +
        state.categories.length +
        state.brands.length +
        state.shopProvinces.length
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
