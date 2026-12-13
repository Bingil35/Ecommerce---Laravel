import { Head, Link, usePage } from '@inertiajs/react';
import { ChevronLeft, ChevronRight } from 'lucide-react';
import {
    CategoryBreadcrumb,
    CategorySidebar,
    CategorySidebarSkeleton,
    SubcategoryChips,
    categoryTrail,
} from '@/components/storefront/category-nav';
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
    categories as categoriesApi,
    products as productsApi,
} from '@/routes/api/public';
import type { PublicCategory, PublicPage, PublicProduct } from '@/types';

const PER_PAGE = 24;
const FILTERS = ['category', 'shop', 'featured'] as const;
const GRID = 'md:grid-cols-3 lg:grid-cols-4';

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

export default function ProductList() {
    const filters = readFilters(usePage().url);
    const page = Number(filters.page ?? 1);
    const list = usePublicApi<PublicPage<PublicProduct>>(
        productsApi.url({ query: { ...filters, perPage: PER_PAGE } }),
    );
    const tree = usePublicApi<PublicCategory[]>(categoriesApi.url());
    const trail =
        filters.category && tree.data
            ? categoryTrail(tree.data, filters.category)
            : [];
    const category = trail.at(-1);

    const missingCategory =
        list.error?.status === 404 && filters.category !== undefined;
    const title = missingCategory
        ? 'Không tìm thấy danh mục'
        : (category?.name ??
          (filters.shop && list.data?.items[0]?.shop.name) ??
          (filters.featured === '1' ? 'Gợi ý hôm nay' : 'Tất cả sản phẩm'));
    const pageHref = (target: number) =>
        products({ query: { ...filters, page: target } });
    const pagination = list.data?.pagination;

    return (
        <>
            <Head title={title} />
            <StorefrontShell>
                <section aria-labelledby="product-list" className="space-y-6">
                    <header className="space-y-2">
                        <CategoryBreadcrumb trail={trail} />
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

                    <div className="lg:grid lg:grid-cols-[200px_minmax(0,1fr)] lg:gap-6">
                        <aside className="hidden lg:block">
                            {tree.loading && <CategorySidebarSkeleton />}
                            {tree.data && (
                                <CategorySidebar
                                    tree={tree.data}
                                    trail={trail}
                                />
                            )}
                        </aside>

                        <div className="space-y-4">
                            <div className="lg:hidden">
                                <SubcategoryChips trail={trail} />
                            </div>

                            {pagination && (
                                <p className="text-sm text-kala-muted">
                                    {pagination.total} sản phẩm
                                </p>
                            )}

                            {list.loading && (
                                <ProductGridSkeleton
                                    count={12}
                                    className={GRID}
                                />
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
                            {list.data && (
                                <ProductGrid
                                    products={list.data.items}
                                    emptyMessage="Không có sản phẩm nào phù hợp."
                                    className={GRID}
                                />
                            )}

                            {pagination && pagination.lastPage > 1 && (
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
                    </div>
                </section>
            </StorefrontShell>
        </>
    );
}
