import { Head, router, usePage } from '@inertiajs/react';
import { SlidersHorizontal, X } from 'lucide-react';
import { useEffect, useRef, useState } from 'react';
import { categoryTrail } from '@/components/storefront/category-nav';
import { EmptyState, LoadError } from '@/components/storefront/load-error';
import { Pagination } from '@/components/storefront/pagination';
import {
    ProductGrid,
    ProductGridSkeleton,
} from '@/components/storefront/product-grid';
import {
    priceLabel,
    SearchFilters,
} from '@/components/storefront/search-filters';
import type { PriceRangeHandle } from '@/components/storefront/search-filters';
import { StorefrontShell } from '@/components/storefront/storefront-shell';
import { Button } from '@/components/ui/button';
import {
    Sheet,
    SheetContent,
    SheetFooter,
    SheetHeader,
    SheetTitle,
} from '@/components/ui/sheet';
import { usePublicApi } from '@/hooks/use-public-api';
import {
    activeFilterCount,
    EMPTY_FILTERS,
    parseSearch,
    resetForField,
    searchParams,
    SORT_OPTIONS,
    withQuery,
} from '@/lib/product-search';
import type { SearchState, SortValue } from '@/lib/product-search';
import { formatNumber } from '@/lib/storefront';
import { cn } from '@/lib/utils';
import { search } from '@/routes';
import {
    brands as brandsApi,
    categories as categoriesApi,
    products as productsApi,
    shopLocations as shopLocationsApi,
} from '@/routes/api/public';
import type {
    PublicBrand,
    PublicCategory,
    PublicPage,
    PublicProduct,
    PublicShopLocation,
} from '@/types';

/** perPage mặc định của API (SearchProductsRequest::PER_PAGE): số thẻ skeleton lần tải đầu. */
const PER_PAGE = 24;
const GRID = 'sm:grid-cols-3 md:grid-cols-3 lg:grid-cols-3 xl:grid-cols-4';

type Chip = { key: string; label: string; remove: Partial<SearchState> };

export default function SearchPage() {
    const state = parseSearch(usePage().url);
    const list = usePublicApi<PublicPage<PublicProduct>>(
        withQuery(productsApi.url(), searchParams(state, { forApi: true })),
    );
    const categories = usePublicApi<PublicCategory[]>(categoriesApi.url());
    const brands = usePublicApi<PublicBrand[]>(brandsApi.url());
    const locations = usePublicApi<PublicShopLocation[]>(
        shopLocationsApi.url(),
    );
    const [drawerOpen, setDrawerOpen] = useState(false);
    const headingRef = useRef<HTMLHeadingElement>(null);
    const drawerPriceRef = useRef<PriceRangeHandle>(null);
    // Nút "Áp dụng" chung của bảng lọc: lưu khoảng giá đang nhập rồi mới đóng; giá sai thì giữ bảng mở.
    const applyDrawer = () => {
        if (drawerPriceRef.current?.apply() !== false) {
            setDrawerOpen(false);
        }
    };

    // Đổi URL phía client (không tải lại trang): Back/Forward và tải lại đều đọc lại từ URL.
    const go = (next: SearchState, mode: 'push' | 'replace' = 'push') =>
        router[mode]({
            url: withQuery(search.url(), searchParams(next)),
            preserveScroll: true,
            preserveState: true,
        });
    // Đổi bộ lọc, sắp xếp hoặc từ khóa thì về trang 1.
    const update = (patch: Partial<SearchState>) =>
        go({ ...state, ...patch, page: 1 });
    const clearFilters = () => update(EMPTY_FILTERS);
    const goToPage = (page: number) => {
        go({ ...state, page });
        headingRef.current?.scrollIntoView({ block: 'start' });
        headingRef.current?.focus({ preventScroll: true });
    };

    // page quá lớn (URL sửa tay hoặc dữ liệu giảm): chuyển về trang cuối, không thêm lịch sử.
    const overflow =
        list.data !== null &&
        list.data.items.length === 0 &&
        list.data.pagination.total > 0 &&
        state.page > list.data.pagination.lastPage
            ? list.data.pagination.lastPage
            : null;
    useEffect(() => {
        if (overflow !== null) {
            router.replace({
                url: withQuery(
                    search.url(),
                    searchParams({
                        ...parseSearch(window.location.href),
                        page: overflow,
                    }),
                ),
                preserveScroll: true,
                preserveState: true,
            });
        }
    }, [overflow]);

    const filterCount = activeFilterCount(state);
    const hasCriteria = filterCount > 0 || state.q !== '';
    // Trong lúc tải trang/bộ lọc mới: giữ kết quả cũ (mờ đi) thay vì xóa trắng.
    const page = list.data ?? (list.loading ? list.previousData : null);
    const stale = list.loading && page !== null;
    const error = list.error;
    const fieldErrors = error?.status === 422 ? (error.errors ?? {}) : null;
    const priceError =
        fieldErrors?.priceMin?.[0] ?? fieldErrors?.priceMax?.[0] ?? undefined;

    const title = state.q
        ? `Kết quả tìm kiếm: “${state.q}”`
        : 'Tất cả sản phẩm';

    const chips: Chip[] = [];
    if (state.q) {
        chips.push({
            key: 'q',
            label: `Từ khóa: ${state.q}`,
            remove: { q: '' },
        });
    }
    for (const value of state.categories) {
        const node = categoryTrail(categories.data ?? [], value).at(-1);
        chips.push({
            key: `category-${value}`,
            label: `Danh mục: ${node?.name ?? value}`,
            remove: {
                categories: state.categories.filter((c) => c !== value),
            },
        });
    }
    for (const value of state.brands) {
        const brand = brands.data?.find(
            (b) => b.slug === value || b.id === value,
        );
        chips.push({
            key: `brand-${value}`,
            label: `Thương hiệu: ${brand?.name ?? value}`,
            remove: { brands: state.brands.filter((b) => b !== value) },
        });
    }
    if (state.shop) {
        const shop = page?.items.find(
            (item) =>
                item.shop.slug === state.shop || item.shop.id === state.shop,
        )?.shop;
        chips.push({
            key: 'shop',
            label: `Cửa hàng: ${shop?.name ?? state.shop}`,
            remove: { shop: '' },
        });
    }
    for (const value of state.shopProvinces) {
        chips.push({
            key: `province-${value}`,
            label: `Địa chỉ: ${value}`,
            remove: {
                shopProvinces: state.shopProvinces.filter((p) => p !== value),
            },
        });
    }
    if (state.priceMin !== null || state.priceMax !== null) {
        chips.push({
            key: 'price',
            label: `Giá: ${priceLabel(state.priceMin, state.priceMax)}`,
            remove: { priceMin: null, priceMax: null },
        });
    }
    if (state.ratingMin !== null) {
        chips.push({
            key: 'rating',
            label: `Từ ${state.ratingMin} sao`,
            remove: { ratingMin: null },
        });
    }
    if (state.inStock !== null) {
        chips.push({
            key: 'stock',
            label: state.inStock ? 'Còn hàng' : 'Hết hàng',
            remove: { inStock: null },
        });
    }
    if (state.featured !== null) {
        chips.push({
            key: 'featured',
            label: state.featured ? 'Nổi bật' : 'Không nổi bật',
            remove: { featured: null },
        });
    }

    // Bảng lọc mobile có nút "Áp dụng" chung nên khoảng giá dùng ref thay cho nút riêng.
    const filters = (inDrawer: boolean) => (
        <SearchFilters
            state={state}
            onChange={update}
            categories={categories}
            brands={brands}
            locations={locations}
            priceError={priceError}
            priceRef={inDrawer ? drawerPriceRef : undefined}
        />
    );

    return (
        <>
            <Head title={title} />
            <StorefrontShell>
                <section aria-labelledby="search-title" className="space-y-5">
                    <header className="space-y-1">
                        <h1
                            id="search-title"
                            ref={headingRef}
                            tabIndex={-1}
                            className="scroll-mt-28 rounded text-2xl font-bold break-words text-kala-navy outline-none focus-visible:ring-2 focus-visible:ring-kala-blue sm:text-3xl"
                        >
                            {title}
                        </h1>
                        <p className="text-sm text-kala-muted">
                            {state.q
                                ? 'Dùng thanh tìm kiếm trên header để đổi từ khóa.'
                                : 'Khám phá các sản phẩm đang được bán trên Kala.'}
                        </p>
                    </header>

                    <div className="grid gap-6 lg:grid-cols-[15rem_minmax(0,1fr)]">
                        <aside
                            aria-label="Bộ lọc"
                            className="hidden self-start rounded-2xl border border-kala-field-border/70 bg-white p-4 lg:block"
                        >
                            <div className="mb-4 flex items-center justify-between">
                                <h2 className="font-semibold text-kala-navy">
                                    Bộ lọc
                                </h2>
                                {filterCount > 0 && (
                                    <button
                                        type="button"
                                        onClick={clearFilters}
                                        className="rounded-sm text-sm font-medium text-kala-blue outline-none hover:underline focus-visible:ring-2 focus-visible:ring-kala-blue"
                                    >
                                        Xóa tất cả
                                    </button>
                                )}
                            </div>
                            {filters(false)}
                        </aside>

                        <div className="min-w-0 space-y-4">
                            <div className="flex flex-wrap items-center justify-between gap-3">
                                <div className="flex items-center gap-3">
                                    <Button
                                        type="button"
                                        variant="outline"
                                        onClick={() => setDrawerOpen(true)}
                                        className="rounded-full lg:hidden"
                                    >
                                        <SlidersHorizontal />
                                        Bộ lọc
                                        {filterCount > 0 && (
                                            <span className="flex h-5 min-w-5 items-center justify-center rounded-full bg-kala-blue px-1 text-xs text-white">
                                                {filterCount}
                                                <span className="sr-only">
                                                    {' '}
                                                    bộ lọc đang bật
                                                </span>
                                            </span>
                                        )}
                                    </Button>
                                    <p
                                        aria-live="polite"
                                        className="text-sm text-kala-muted"
                                    >
                                        {page
                                            ? `${formatNumber(page.pagination.total)} sản phẩm`
                                            : ''}
                                    </p>
                                </div>
                                <label className="flex items-center gap-2 text-sm text-kala-muted">
                                    Sắp xếp
                                    <select
                                        value={state.sort}
                                        onChange={(e) =>
                                            update({
                                                sort: e.target
                                                    .value as SortValue,
                                            })
                                        }
                                        className="h-9 rounded-full border border-kala-field-border bg-white px-3 text-sm text-kala-navy outline-none focus-visible:border-kala-blue focus-visible:ring-2 focus-visible:ring-kala-blue-ring/60"
                                    >
                                        {SORT_OPTIONS.map((option) => (
                                            <option
                                                key={option.value}
                                                value={option.value}
                                            >
                                                {option.label}
                                            </option>
                                        ))}
                                    </select>
                                </label>
                            </div>

                            {chips.length > 0 && (
                                <div className="-mx-4 flex items-center gap-2 overflow-x-auto px-4 pb-1 sm:mx-0 sm:flex-wrap sm:px-0">
                                    {chips.map((chip) => (
                                        <span
                                            key={chip.key}
                                            className="inline-flex max-w-64 shrink-0 items-center gap-1 rounded-full bg-kala-panel py-1 pr-1 pl-3 text-xs text-kala-navy"
                                        >
                                            <span className="truncate">
                                                {chip.label}
                                            </span>
                                            <button
                                                type="button"
                                                aria-label={`Bỏ ${chip.label}`}
                                                onClick={() =>
                                                    update(chip.remove)
                                                }
                                                className="flex size-5 shrink-0 items-center justify-center rounded-full text-kala-muted outline-none hover:bg-white hover:text-kala-navy focus-visible:ring-2 focus-visible:ring-kala-blue"
                                            >
                                                <X className="size-3" />
                                            </button>
                                        </span>
                                    ))}
                                    {filterCount > 0 && (
                                        <button
                                            type="button"
                                            onClick={clearFilters}
                                            className="shrink-0 rounded-sm px-1 text-xs font-medium text-kala-blue outline-none hover:underline focus-visible:ring-2 focus-visible:ring-kala-blue"
                                        >
                                            Xóa tất cả
                                        </button>
                                    )}
                                </div>
                            )}

                            <div aria-busy={list.loading} className="space-y-4">
                                {error && fieldErrors && (
                                    <div
                                        role="alert"
                                        className="space-y-2 rounded-xl border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-900"
                                    >
                                        <p>
                                            Một số điều kiện lọc không hợp lệ:
                                        </p>
                                        <ul className="list-disc pl-5">
                                            {Object.values(fieldErrors)
                                                .flat()
                                                .map((message) => (
                                                    <li key={message}>
                                                        {message}
                                                    </li>
                                                ))}
                                        </ul>
                                        <Button
                                            type="button"
                                            variant="outline"
                                            size="sm"
                                            onClick={() =>
                                                update(
                                                    Object.assign(
                                                        {},
                                                        ...Object.keys(
                                                            fieldErrors,
                                                        ).map(resetForField),
                                                    ),
                                                )
                                            }
                                            className="rounded-full"
                                        >
                                            Bỏ điều kiện không hợp lệ
                                        </Button>
                                    </div>
                                )}
                                {error && error.status === 404 && (
                                    <div className="space-y-3 rounded-xl border border-dashed border-kala-field-border bg-white/60 px-6 py-10 text-center text-sm text-kala-muted">
                                        <p>
                                            {error.message} Hãy chọn bộ lọc
                                            khác.
                                        </p>
                                        <Button
                                            type="button"
                                            variant="outline"
                                            onClick={clearFilters}
                                            className="rounded-full"
                                        >
                                            Xóa bộ lọc
                                        </Button>
                                    </div>
                                )}
                                {error &&
                                    !fieldErrors &&
                                    error.status !== 404 && (
                                        <LoadError
                                            message={error.message}
                                            onRetry={list.retry}
                                        />
                                    )}

                                {!error && page === null && (
                                    <ProductGridSkeleton
                                        count={PER_PAGE}
                                        className={GRID}
                                    />
                                )}

                                {!error &&
                                    page !== null &&
                                    page.items.length === 0 &&
                                    overflow === null &&
                                    (hasCriteria ? (
                                        <div className="space-y-3 rounded-xl border border-dashed border-kala-field-border bg-white/60 px-6 py-10 text-center">
                                            <p className="font-medium text-kala-navy">
                                                Không tìm thấy sản phẩm phù hợp.
                                            </p>
                                            <p className="text-sm text-kala-muted">
                                                Thử từ khóa khác, kiểm tra chính
                                                tả hoặc bỏ bớt bộ lọc.
                                            </p>
                                            {filterCount > 0 && (
                                                <Button
                                                    type="button"
                                                    variant="outline"
                                                    onClick={clearFilters}
                                                    className="rounded-full"
                                                >
                                                    Xóa bộ lọc
                                                </Button>
                                            )}
                                        </div>
                                    ) : (
                                        <EmptyState message="Chưa có sản phẩm." />
                                    ))}

                                {!error &&
                                    page !== null &&
                                    page.items.length > 0 && (
                                        <div
                                            className={cn(
                                                'transition-opacity',
                                                stale &&
                                                    'pointer-events-none opacity-50',
                                            )}
                                        >
                                            <ProductGrid
                                                products={page.items}
                                                className={GRID}
                                            />
                                        </div>
                                    )}

                                {!error && page !== null && (
                                    <Pagination
                                        page={state.page}
                                        lastPage={page.pagination.lastPage}
                                        onPage={goToPage}
                                    />
                                )}
                            </div>
                        </div>
                    </div>
                </section>

                <Sheet open={drawerOpen} onOpenChange={setDrawerOpen}>
                    <SheetContent
                        side="left"
                        aria-describedby={undefined}
                        className="flex w-[88vw] max-w-sm flex-col gap-0 bg-white p-0"
                    >
                        <SheetHeader className="border-b border-kala-field-border/70 px-4 py-3">
                            <SheetTitle className="text-kala-navy">
                                Bộ lọc
                            </SheetTitle>
                        </SheetHeader>
                        <div className="flex-1 overflow-y-auto px-4 py-4">
                            {filters(true)}
                        </div>
                        <SheetFooter className="flex-row gap-2 border-t border-kala-field-border/70 px-4 py-3">
                            <Button
                                type="button"
                                variant="outline"
                                disabled={filterCount === 0}
                                onClick={clearFilters}
                                className="flex-1 rounded-full"
                            >
                                Xóa tất cả
                            </Button>
                            <Button
                                type="button"
                                onClick={applyDrawer}
                                className="flex-1 rounded-full bg-kala-blue text-white hover:bg-kala-blue-hover"
                            >
                                Áp dụng
                                {page
                                    ? ` (${formatNumber(page.pagination.total)})`
                                    : ''}
                            </Button>
                        </SheetFooter>
                    </SheetContent>
                </Sheet>
            </StorefrontShell>
        </>
    );
}
