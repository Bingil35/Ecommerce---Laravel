import { Head, Link, usePage } from '@inertiajs/react';
import { ChevronLeft, ChevronRight, CircleAlert, RotateCw } from 'lucide-react';
import { BrandFilter } from '@/components/storefront/brand-filter';
import {
    CategoryBreadcrumb,
    SubcategoryChips,
    categoryTrail,
} from '@/components/storefront/category-nav';
import type { KeptFilters } from '@/components/storefront/category-nav';
import { LoadError } from '@/components/storefront/load-error';
import {
    ProductGrid,
    ProductGridSkeleton,
} from '@/components/storefront/product-grid';
import { StorefrontShell } from '@/components/storefront/storefront-shell';
import { Button } from '@/components/ui/button';
import { usePublicApi } from '@/hooks/use-public-api';
import { products } from '@/routes';
import {
    brands as brandsApi,
    categories as categoriesApi,
    products as productsApi,
} from '@/routes/api/public';
import type {
    PublicBrand,
    PublicCategory,
    PublicPage,
    PublicProduct,
} from '@/types';

const PER_PAGE = 24;
const FILTERS = ['category', 'brand', 'shop', 'featured', 'sort'] as const;
const GRID = 'md:grid-cols-4 lg:grid-cols-5';

type Filters = Partial<Record<(typeof FILTERS)[number] | 'page', string>>;

function readFilters(url: string): Filters {
    const params = new URL(url, 'http://localhost').searchParams;
    const filters: Filters = {};
    for (const key of [...FILTERS, 'page'] as const) {
        const value = params.get(key);
        if (value) {
            filters[key] = value;
        }
    }

    return filters;
}

/** Bỏ các khóa này khỏi bộ lọc (đổi danh mục hoặc thương hiệu thì về trang 1). */
function without(filters: Filters, ...keys: (keyof Filters)[]): KeptFilters {
    const rest: KeptFilters = {};
    for (const [key, value] of Object.entries(filters)) {
        if (value && !keys.includes(key as keyof Filters)) {
            rest[key] = value;
        }
    }

    return rest;
}

export default function ProductList() {
    const filters = readFilters(usePage().url);
    const page = Number(filters.page ?? 1);
    const list = usePublicApi<PublicPage<PublicProduct>>(
        productsApi.url({ query: { ...filters, perPage: PER_PAGE } }),
    );
    const tree = usePublicApi<PublicCategory[]>(categoriesApi.url());
    const brands = usePublicApi<PublicBrand[]>(brandsApi.url());
    // Đổi danh mục giữ thương hiệu và các bộ lọc khác; đổi thương hiệu giữ danh mục.
    const keepForCategory = without(filters, 'category', 'page');
    const brandHref = (slug?: string) =>
        products({
            query: {
                ...without(filters, 'brand', 'page'),
                ...(slug ? { brand: slug } : {}),
            },
        });
    const selectedBrands = (filters.brand ?? '')
        .split(',')
        .map((slug) => slug.trim())
        .filter(Boolean);
    const trail =
        filters.category && tree.data
            ? categoryTrail(tree.data, filters.category)
            : [];
    const category = trail.at(-1);

    // Cây danh mục lỗi riêng: vẫn giữ danh sách đã lọc, chỉ báo lỗi ở vùng điều hướng.
    const treeFailed = filters.category !== undefined && tree.error !== null;
    const firstItem = list.data?.items[0];
    const brandName =
        selectedBrands.length === 1
            ? (brands.data?.find((b) => b.slug === selectedBrands[0])?.name ??
              (firstItem?.brand?.slug === selectedBrands[0]
                  ? firstItem.brand.name
                  : undefined))
            : undefined;
    // 404 do slug danh mục, thương hiệu hoặc cửa hàng sai: API nói rõ là cái nào.
    const notFound =
        list.error?.status === 404
            ? list.error.message.replace(/\.$/, '')
            : undefined;
    const title =
        notFound ??
        (category && brandName
            ? `${category.name} · ${brandName}`
            : undefined) ??
        category?.name ??
        (treeFailed ? 'Sản phẩm theo danh mục' : undefined) ??
        brandName ??
        (filters.shop && firstItem?.shop.name) ??
        (filters.featured === '1' ? 'Gợi ý hôm nay' : 'Tất cả sản phẩm');
    const pageHref = (target: number) =>
        products({ query: { ...filters, page: target } });
    const pagination = list.data?.pagination;
    // Trang vượt trang cuối (URL sửa tay hoặc dữ liệu giảm): cho quay về trang cuối, giữ bộ lọc.
    const outOfRange =
        pagination !== undefined &&
        pagination.total > 0 &&
        page > pagination.lastPage;

    return (
        <>
            <Head title={title} />
            <StorefrontShell>
                <section aria-labelledby="product-list" className="space-y-6">
                    <header className="space-y-2">
                        <CategoryBreadcrumb
                            trail={trail}
                            keep={keepForCategory}
                        />
                        <h1
                            id="product-list"
                            className="text-2xl font-bold text-kala-navy sm:text-3xl"
                        >
                            {filters.category && tree.loading ? (
                                <span className="inline-block h-8 w-48 animate-pulse rounded-md bg-primary/10" />
                            ) : (
                                title
                            )}
                        </h1>
                        <p className="text-sm text-kala-muted">
                            Khám phá các sản phẩm đang được bán trên Kala.
                        </p>
                    </header>

                    <div className="space-y-4">
                        {treeFailed ? (
                            <div
                                role="alert"
                                className="flex flex-wrap items-center gap-3 rounded-xl border border-kala-field-border bg-white px-4 py-3 text-sm text-kala-navy"
                            >
                                <CircleAlert className="size-5 shrink-0 text-red-500" />
                                <span className="flex-1">
                                    Không tải được danh mục, nên chưa hiện được
                                    danh mục con.
                                </span>
                                <Button
                                    type="button"
                                    size="sm"
                                    variant="outline"
                                    onClick={tree.retry}
                                    className="rounded-full"
                                >
                                    <RotateCw />
                                    Thử lại
                                </Button>
                            </div>
                        ) : (
                            <SubcategoryChips
                                trail={trail}
                                keep={keepForCategory}
                            />
                        )}

                        <BrandFilter
                            brands={brands.data}
                            loading={brands.loading}
                            failed={brands.error !== null}
                            onRetry={brands.retry}
                            selected={selectedBrands}
                            hrefFor={brandHref}
                        />

                        {pagination && (
                            <p className="text-sm text-kala-muted">
                                {pagination.total} sản phẩm
                            </p>
                        )}

                        {list.loading && (
                            <ProductGridSkeleton count={12} className={GRID} />
                        )}
                        {list.error && (
                            <LoadError
                                message={list.error.message}
                                onRetry={
                                    list.error.status === 404
                                        ? undefined
                                        : list.retry
                                }
                                showHome={list.error.status === 404}
                            />
                        )}
                        {pagination && outOfRange && (
                            <div className="flex flex-col items-center gap-3 rounded-xl border border-dashed border-kala-field-border bg-white/60 px-6 py-10 text-center text-sm text-kala-muted">
                                <p>
                                    Trang {page} không tồn tại. Danh sách này
                                    chỉ có {pagination.lastPage} trang.
                                </p>
                                <Button
                                    asChild
                                    variant="outline"
                                    className="rounded-full"
                                >
                                    <Link href={pageHref(pagination.lastPage)}>
                                        Về trang {pagination.lastPage}
                                    </Link>
                                </Button>
                            </div>
                        )}
                        {list.data && !outOfRange && (
                            <ProductGrid
                                products={list.data.items}
                                emptyMessage="Không có sản phẩm nào phù hợp."
                                className={GRID}
                            />
                        )}

                        {pagination &&
                            !outOfRange &&
                            pagination.lastPage > 1 && (
                                <nav
                                    aria-label="Phân trang"
                                    className="flex items-center justify-center gap-3 pt-2 text-sm"
                                >
                                    {page > 1 ? (
                                        <Button
                                            asChild
                                            variant="outline"
                                            size="sm"
                                            className="rounded-full"
                                        >
                                            <Link href={pageHref(page - 1)}>
                                                <ChevronLeft />
                                                Trang trước
                                            </Link>
                                        </Button>
                                    ) : null}
                                    <span>
                                        Trang {pagination.page} /{' '}
                                        {pagination.lastPage}
                                    </span>
                                    {page < pagination.lastPage ? (
                                        <Button
                                            asChild
                                            variant="outline"
                                            size="sm"
                                            className="rounded-full"
                                        >
                                            <Link href={pageHref(page + 1)}>
                                                Trang sau
                                                <ChevronRight />
                                            </Link>
                                        </Button>
                                    ) : null}
                                </nav>
                            )}
                    </div>
                </section>
            </StorefrontShell>
        </>
    );
}
