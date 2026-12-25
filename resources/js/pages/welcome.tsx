import { Head, Link } from '@inertiajs/react';
import { ArrowRight } from 'lucide-react';
import {
    BannerCarousel,
    BannerSkeleton,
} from '@/components/storefront/banner-carousel';
import {
    CategoryStrip,
    CategoryStripSkeleton,
} from '@/components/storefront/category-strip';
import { EmptyState, LoadError } from '@/components/storefront/load-error';
import {
    ProductGrid,
    ProductGridSkeleton,
} from '@/components/storefront/product-grid';
import { SectionHeading } from '@/components/storefront/section-heading';
import { StorefrontShell } from '@/components/storefront/storefront-shell';
import { FlashSaleSection } from '@/components/storefront/flash-sales';
import { Skeleton } from '@/components/ui/skeleton';
import { usePublicApi } from '@/hooks/use-public-api';
import { products } from '@/routes';
import { home as homeApi } from '@/routes/api/public';
import type { PublicHome } from '@/types';

const SUGGESTION_LIMIT = 6;

function HomeSkeleton() {
    return (
        <div className="space-y-10" aria-busy aria-label="Đang tải trang chủ">
            <BannerSkeleton />
            <section className="space-y-4">
                <Skeleton className="h-6 w-32" />
                <CategoryStripSkeleton />
            </section>
            <section className="space-y-4">
                <Skeleton className="h-6 w-40" />
                <ProductGridSkeleton />
            </section>
        </div>
    );
}

function HomeContent({ data }: { data: PublicHome }) {
    // Chưa có sản phẩm nổi bật thì lấy sản phẩm mới để mục gợi ý không trống.
    const featured = data.featuredProducts.length > 0;
    const suggestions = (
        featured ? data.featuredProducts : data.newProducts
    ).slice(0, SUGGESTION_LIMIT);

    return (
        <>
            <BannerCarousel banners={data.banners} />
            <FlashSaleSection compact />

            <section aria-labelledby="home-categories">
                <SectionHeading
                    id="home-categories"
                    title="Danh mục"
                    subtitle="Khám phá sản phẩm theo danh mục"
                />
                {data.categories.length > 0 ? (
                    <CategoryStrip categories={data.categories} />
                ) : (
                    <EmptyState message="Chưa có danh mục nào." />
                )}
            </section>

            <section aria-labelledby="home-suggestions">
                <SectionHeading
                    id="home-suggestions"
                    title="Gợi ý hôm nay"
                    subtitle="Sản phẩm nổi bật được chọn dành cho bạn"
                    action={
                        suggestions.length > 0 && (
                            <Link
                                href={products({
                                    // Giữ thứ tự mới nhất như khối trên trang chủ; không có sản phẩm nổi bật thì khối này là hàng mới.
                                    query: featured
                                        ? { featured: 1, sort: 'newest' }
                                        : { sort: 'newest' },
                                })}
                                className="flex shrink-0 items-center gap-1 rounded text-sm font-medium text-kala-blue outline-none hover:underline focus-visible:ring-2 focus-visible:ring-kala-blue"
                            >
                                Xem tất cả
                                <ArrowRight className="size-4" />
                            </Link>
                        )
                    }
                />
                <ProductGrid
                    products={suggestions}
                    emptyMessage="Chưa có sản phẩm nào đang bán."
                />
            </section>
        </>
    );
}

export default function Welcome() {
    const { data, error, loading, retry } = usePublicApi<PublicHome>(
        homeApi.url(),
    );

    return (
        <>
            <Head title="Trang chủ" />
            <StorefrontShell>
                {loading && <HomeSkeleton />}
                {error && <LoadError message={error.message} onRetry={retry} />}
                {data && <HomeContent data={data} />}
            </StorefrontShell>
        </>
    );
}
