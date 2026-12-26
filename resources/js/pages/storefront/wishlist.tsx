import { Head, Link } from '@inertiajs/react';
import { ChevronRight, Heart, Trash2 } from 'lucide-react';
import { useState } from 'react';
import { toast } from 'sonner';
import { LoadError } from '@/components/storefront/load-error';
import { Pagination } from '@/components/storefront/pagination';
import { ProductCardSkeleton } from '@/components/storefront/product-card';
import { StorefrontShell } from '@/components/storefront/storefront-shell';
import { CategoryTabs } from '@/components/storefront/wishlist/category-tabs';
import { ConfirmClearDialog } from '@/components/storefront/wishlist/confirm-clear-dialog';
import { WishlistEmptyState } from '@/components/storefront/wishlist/wishlist-empty-state';
import { WishlistProductCard } from '@/components/storefront/wishlist/wishlist-product-card';
import { WishlistToolbar } from '@/components/storefront/wishlist/wishlist-toolbar';
import { useWishlist } from '@/hooks/use-wishlist';
import { errorMessage } from '@/lib/cart-api';
import { formatNumber } from '@/lib/storefront';
import { cn } from '@/lib/utils';
import { addToWishlist, refreshWishlistCount } from '@/lib/wishlist-api';
import { setWishlistStatus } from '@/lib/wishlist-status';
import type { WishlistItem } from '@/lib/wishlist-api';
import { home } from '@/routes';

/** 2 cột (<768), 3 (≥768), 4 (≥1024), 5 (≥1280). */
const GRID =
    'grid grid-cols-2 gap-3 md:grid-cols-3 lg:grid-cols-4 xl:grid-cols-5';

/** Trang "Sản phẩm yêu thích" (SCRUM-88). */
export default function WishlistPage() {
    const wishlist = useWishlist();
    const { query, data, error } = wishlist;
    const [confirmOpen, setConfirmOpen] = useState(false);
    const [clearing, setClearing] = useState(false);

    const totalAll = data?.meta.totalAll ?? 0;
    const fieldErrors = error?.status === 422 ? (error.errors ?? {}) : null;
    const priceError =
        fieldErrors?.priceFrom?.[0] ?? fieldErrors?.priceTo?.[0] ?? undefined;

    const onRemoved = (item: WishlistItem) => {
        wishlist.markRemoved(item);
        toast('Đã bỏ khỏi yêu thích', {
            description: item.name,
            action: {
                label: 'Hoàn tác',
                onClick: () => {
                    addToWishlist(item.id).then(
                        () => {
                            setWishlistStatus(item.id, true);
                            wishlist.markRestored(item);
                            refreshWishlistCount();
                        },
                        (reason: unknown) => toast.error(errorMessage(reason)),
                    );
                },
            },
        });
    };

    const confirmClear = async () => {
        setClearing(true);
        try {
            await wishlist.clearAll();
            setConfirmOpen(false);
            toast.success('Đã xóa tất cả sản phẩm yêu thích.');
        } catch (reason) {
            toast.error(errorMessage(reason));
        } finally {
            setClearing(false);
        }
    };

    return (
        <StorefrontShell>
            <Head title="Sản phẩm yêu thích" />
            <div className="space-y-5">
                <nav aria-label="Breadcrumb">
                    <ol className="flex items-center gap-1.5 text-[13px]">
                        <li>
                            <Link
                                href={home()}
                                className="text-kala-muted outline-none hover:text-kala-blue focus-visible:underline"
                            >
                                Trang chủ
                            </Link>
                        </li>
                        <li aria-hidden>
                            <ChevronRight className="size-3.5 text-kala-muted" />
                        </li>
                        <li
                            aria-current="page"
                            className="font-medium text-kala-navy"
                        >
                            Sản phẩm yêu thích
                        </li>
                    </ol>
                </nav>

                <div className="flex flex-wrap items-start justify-between gap-3">
                    <div>
                        <h1 className="flex items-center gap-2 text-2xl font-bold text-kala-navy">
                            <Heart
                                aria-hidden
                                className="size-6 fill-rose-500 text-rose-500"
                            />
                            Sản phẩm yêu thích
                        </h1>
                        <p
                            className="mt-1 text-sm text-kala-muted"
                            aria-live="polite"
                        >
                            {data === null
                                ? '\u00a0'
                                : `${formatNumber(totalAll)} sản phẩm`}
                        </p>
                    </div>
                    {totalAll > 0 && (
                        <button
                            type="button"
                            onClick={() => setConfirmOpen(true)}
                            className="inline-flex h-9 items-center gap-1.5 rounded-full border border-rose-200 bg-rose-50 px-4 text-sm font-medium text-rose-600 outline-none hover:bg-rose-100 focus-visible:ring-2 focus-visible:ring-rose-300"
                        >
                            <Trash2 className="size-4" />
                            Xóa tất cả
                        </button>
                    )}
                </div>

                <WishlistToolbar
                    query={query}
                    onChange={wishlist.update}
                    priceError={priceError}
                />

                {data !== null && data.meta.totalAll > 0 && (
                    <CategoryTabs
                        categories={data.meta.categories}
                        totalAll={data.meta.totalAll}
                        selected={query.categoryId}
                        onSelect={(categoryId) =>
                            wishlist.update({ categoryId })
                        }
                    />
                )}

                <section
                    aria-label="Danh sách sản phẩm yêu thích"
                    aria-busy={wishlist.loading}
                >
                    {error !== null && fieldErrors === null ? (
                        <LoadError
                            message="Không thể tải danh sách. Vui lòng thử lại."
                            onRetry={wishlist.retry}
                        />
                    ) : data === null ||
                      (data.items.length === 0 && wishlist.loading) ? (
                        <GridSkeleton />
                    ) : data.items.length === 0 ? (
                        <WishlistEmptyState
                            kind={
                                data.meta.totalAll === 0 ? 'empty' : 'no-match'
                            }
                            onClearFilters={wishlist.clearFilters}
                        />
                    ) : (
                        <div className="space-y-6">
                            <ul
                                className={cn(
                                    GRID,
                                    'transition-opacity',
                                    wishlist.stale && 'opacity-60',
                                )}
                            >
                                {data.items.map((item) => (
                                    <li key={item.id}>
                                        <WishlistProductCard
                                            item={item}
                                            onRemoved={onRemoved}
                                        />
                                    </li>
                                ))}
                            </ul>
                            <Pagination
                                page={data.pagination.page}
                                lastPage={data.pagination.lastPage}
                                // Đang tải lại (sau khi bỏ yêu thích, đổi trang…): số trang và các mục có thể
                                // đã dồn, nên chờ dữ liệu mới rồi mới cho chuyển trang.
                                disabled={wishlist.loading}
                                onPage={(page) => {
                                    wishlist.goToPage(page);
                                    window.scrollTo({
                                        top: 0,
                                        behavior: 'smooth',
                                    });
                                }}
                            />
                        </div>
                    )}
                </section>
            </div>

            <ConfirmClearDialog
                open={confirmOpen}
                onOpenChange={setConfirmOpen}
                onConfirm={confirmClear}
                busy={clearing}
            />
        </StorefrontShell>
    );
}

/** ~2 hàng card giữ chỗ trong lúc tải, cùng lưới với danh sách để không nhảy bố cục. */
function GridSkeleton() {
    return (
        <div className={GRID}>
            {Array.from({ length: 10 }, (_, i) => (
                <ProductCardSkeleton key={i} />
            ))}
        </div>
    );
}
