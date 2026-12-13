import { Head, Link, usePage } from '@inertiajs/react';
import { ChevronLeft, ChevronRight } from 'lucide-react';
import { LoadError } from '@/components/storefront/load-error';
import {
    ProductGrid,
    ProductGridSkeleton,
} from '@/components/storefront/product-grid';
import { StorefrontShell } from '@/components/storefront/storefront-shell';
import { Button } from '@/components/ui/button';
import { usePublicApi } from '@/hooks/use-public-api';
import { home, products } from '@/routes';
import {
    categories as categoriesApi,
    products as productsApi,
} from '@/routes/api/public';
import type { PublicCategory, PublicPage, PublicProduct } from '@/types';

const PER_PAGE = 24;
const FILTERS = ['category', 'shop', 'featured'] as const;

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

function findCategory(
    tree: PublicCategory[],
    slug: string,
): PublicCategory | null {
    for (const node of tree) {
        if (node.slug === slug) {
            return node;
        }
        const child = findCategory(node.children, slug);
        if (child) {
            return child;
        }
    }

    return null;
}

const chip =
    'rounded-full border border-kala-field-border bg-white px-3 py-1 text-sm text-kala-navy outline-none hover:border-kala-blue hover:text-kala-blue focus-visible:ring-2 focus-visible:ring-kala-blue dark:border-border dark:bg-card dark:text-foreground';

export default function ProductList() {
    const filters = readFilters(usePage().url);
    const page = Number(filters.page ?? 1);
    const list = usePublicApi<PublicPage<PublicProduct>>(
        productsApi.url({ query: { ...filters, perPage: PER_PAGE } }),
    );
    const tree = usePublicApi<PublicCategory[]>(categoriesApi.url());
    const category =
        filters.category && tree.data
            ? findCategory(tree.data, filters.category)
            : null;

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
                <section aria-labelledby="product-list" className="space-y-5">
                    <div className="space-y-1">
                        <Link
                            href={home()}
                            className="text-sm text-kala-blue hover:underline dark:text-blue-400"
                        >
                            Trang chủ
                        </Link>
                        <h1
                            id="product-list"
                            className="text-2xl font-semibold text-kala-navy dark:text-foreground"
                        >
                            {filters.category && tree.loading ? (
                                <span className="inline-block h-7 w-48 animate-pulse rounded-md bg-primary/10" />
                            ) : (
                                title
                            )}
                        </h1>
                        {pagination && (
                            <p className="text-sm text-kala-muted dark:text-muted-foreground">
                                {pagination.total} sản phẩm
                            </p>
                        )}
                    </div>

                    {category && category.children.length > 0 && (
                        <nav
                            aria-label="Danh mục con"
                            className="flex flex-wrap gap-2"
                        >
                            {category.children.map((child) => (
                                <Link
                                    key={child.id}
                                    href={products({
                                        query: { category: child.slug },
                                    })}
                                    className={chip}
                                >
                                    {child.name}
                                </Link>
                            ))}
                        </nav>
                    )}

                    {list.loading && <ProductGridSkeleton count={12} />}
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
                        />
                    )}

                    {pagination && pagination.lastPage > 1 && (
                        <nav
                            aria-label="Phân trang"
                            className="flex items-center justify-center gap-3 text-sm"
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
                                Trang {pagination.page} / {pagination.lastPage}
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
                </section>
            </StorefrontShell>
        </>
    );
}
