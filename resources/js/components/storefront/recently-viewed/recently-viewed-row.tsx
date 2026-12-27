import { Link, router } from '@inertiajs/react';
import {
    Clock,
    ImageOff,
    LoaderCircle,
    ShoppingCart,
    Star,
    X,
} from 'lucide-react';
import { useState } from 'react';
import { toast } from 'sonner';
import { WishlistButton } from '@/components/storefront/wishlist-button';
import { Skeleton } from '@/components/ui/skeleton';
import { errorMessage } from '@/lib/cart-api';
import { addVariantToCart, formatViewedTime } from '@/lib/recently-viewed-api';
import type { RecentlyViewedItem } from '@/lib/recently-viewed-api';
import { discountPercent, formatNumber, formatPrice } from '@/lib/storefront';
import { cn } from '@/lib/utils';
import { cart } from '@/routes';
import { show } from '@/routes/products';

const ROUND_BUTTON =
    'inline-flex size-9 shrink-0 items-center justify-center rounded-full border border-[#E2E8F5] bg-white outline-none transition-colors focus-visible:ring-2 focus-visible:ring-kala-blue focus-visible:ring-offset-1';

const CART_BUTTON =
    'inline-flex h-9 min-w-0 flex-1 whitespace-nowrap sm:flex-none sm:shrink-0 items-center justify-center gap-1.5 rounded-[10px] border border-kala-blue bg-white px-3 text-sm font-medium text-kala-blue outline-none transition-colors hover:bg-kala-panel focus-visible:ring-2 focus-visible:ring-kala-blue-ring disabled:cursor-not-allowed disabled:border-[#E2E8F5] disabled:text-kala-muted disabled:hover:bg-white';

/** Một dòng sản phẩm đã xem: ảnh, tên, giá, đánh giá, tồn kho, giờ xem và các nút thao tác. */
export function RecentlyViewedRow({
    item,
    now,
    wishlisted,
    onRemove,
}: {
    item: RecentlyViewedItem;
    now: Date;
    /** Trạng thái yêu thích từ useWishlistStatuses; null là đang tải. */
    wishlisted: boolean | null;
    onRemove: (item: RecentlyViewedItem) => void;
}) {
    const [imageFailed, setImageFailed] = useState(false);
    const discount = discountPercent(item.price, item.comparePrice);
    const href = show(item.slug);
    const inStock = item.availableStock > 0;

    return (
        <li className="flex flex-wrap gap-x-4 gap-y-3 p-4 sm:flex-nowrap sm:items-center">
            <Link
                href={href}
                tabIndex={-1}
                aria-hidden
                className="flex size-[88px] shrink-0 items-center justify-center overflow-hidden rounded-xl bg-[#E6EAF5]"
            >
                {item.thumbnailUrl && !imageFailed ? (
                    <img
                        src={item.thumbnailUrl}
                        alt=""
                        loading="lazy"
                        onError={() => setImageFailed(true)}
                        className="size-full object-cover"
                    />
                ) : (
                    <ImageOff className="size-7 text-kala-muted/60" />
                )}
            </Link>

            <div className="min-w-0 flex-1 space-y-1.5">
                <h3 className="line-clamp-2 text-sm leading-snug font-semibold text-kala-navy">
                    <Link
                        href={href}
                        className="outline-none hover:text-kala-blue focus-visible:underline"
                    >
                        {item.name}
                    </Link>
                </h3>
                <div className="flex flex-wrap items-baseline gap-x-2 gap-y-1">
                    <span className="text-base font-bold text-kala-blue">
                        {formatPrice(item.price)}
                    </span>
                    {discount !== null && item.comparePrice && (
                        <>
                            <span className="text-xs text-kala-muted line-through">
                                <span className="sr-only">Giá gốc </span>
                                {formatPrice(item.comparePrice)}
                            </span>
                            <span className="rounded bg-rose-50 px-1.5 py-0.5 text-[11px] font-semibold text-[#C4223C]">
                                -{discount}%
                            </span>
                        </>
                    )}
                </div>
                <div className="flex flex-wrap items-center gap-x-3 gap-y-1 text-xs text-kala-muted">
                    <span className="inline-flex items-center gap-1">
                        <Star
                            aria-hidden
                            className="size-3.5 fill-amber-400 text-amber-400"
                        />
                        <span className="sr-only">Đánh giá </span>
                        {item.ratingCount > 0
                            ? `${Number(item.ratingAverage).toFixed(1)} (${formatNumber(item.ratingCount)})`
                            : '0.0'}
                    </span>
                    <span
                        className={cn(!inStock && 'font-medium text-[#C4223C]')}
                    >
                        {inStock
                            ? `Còn ${formatNumber(item.availableStock)}`
                            : 'Hết hàng'}
                    </span>
                </div>
            </div>

            <div className="flex w-full flex-col gap-2 sm:w-auto sm:items-end sm:justify-center">
                {item.viewedAt && (
                    <span className="inline-flex items-center gap-1 text-xs whitespace-nowrap text-kala-muted">
                        <Clock aria-hidden className="size-3.5" />
                        <span className="sr-only">Đã xem lúc </span>
                        <time dateTime={item.viewedAt}>
                            {formatViewedTime(item.viewedAt, now)}
                        </time>
                    </span>
                )}
                <div className="flex w-full items-center gap-2 sm:w-auto">
                    <CartAction item={item} inStock={inStock} />
                    <WishlistButton
                        productId={item.id}
                        active={wishlisted}
                        size="md"
                        className={cn(ROUND_BUTTON, 'shadow-none')}
                    />
                    <button
                        type="button"
                        onClick={() => onRemove(item)}
                        aria-label="Xóa khỏi lịch sử đã xem"
                        title="Xóa khỏi lịch sử đã xem"
                        className={cn(
                            ROUND_BUTTON,
                            'text-kala-muted hover:border-rose-200 hover:bg-rose-50 hover:text-[#C4223C]',
                        )}
                    >
                        <X className="size-4" />
                    </button>
                </div>
            </div>
        </li>
    );
}

/**
 * Sản phẩm một biến thể: thêm thẳng vào giỏ (số lượng 1). Nhiều biến thể: dẫn sang trang chi tiết để chọn.
 * Hết hàng: nút bị khóa.
 */
function CartAction({
    item,
    inStock,
}: {
    item: RecentlyViewedItem;
    inStock: boolean;
}) {
    const [adding, setAdding] = useState(false);

    if (inStock && item.defaultVariantId === null) {
        return (
            <Link
                href={show(item.slug)}
                className={CART_BUTTON}
                aria-label={`Chọn phân loại cho ${item.name}`}
            >
                <ShoppingCart aria-hidden className="size-4" />
                Chọn phân loại
            </Link>
        );
    }

    const add = async () => {
        if (!item.defaultVariantId || adding) {
            return;
        }
        setAdding(true);
        try {
            await addVariantToCart(item.defaultVariantId);
            router.flushAll();
            toast.success('Đã thêm vào giỏ hàng', {
                description: item.name,
                action: {
                    label: 'Xem giỏ hàng',
                    onClick: () => router.visit(cart()),
                },
            });
        } catch (error) {
            toast.error(errorMessage(error));
        } finally {
            setAdding(false);
        }
    };

    return (
        <button
            type="button"
            onClick={() => void add()}
            disabled={!inStock || adding}
            aria-label={
                inStock
                    ? `Thêm ${item.name} vào giỏ`
                    : `${item.name} đã hết hàng`
            }
            className={CART_BUTTON}
        >
            {adding ? (
                <LoaderCircle aria-hidden className="size-4 animate-spin" />
            ) : (
                <ShoppingCart aria-hidden className="size-4" />
            )}
            Thêm vào giỏ
        </button>
    );
}

/** Dòng giữ chỗ trong lúc tải, cùng kích thước với dòng thật để không nhảy bố cục. */
export function RecentlyViewedRowSkeleton() {
    return (
        <li className="flex flex-wrap gap-4 p-4 sm:flex-nowrap sm:items-center">
            <Skeleton className="size-[88px] shrink-0 rounded-xl bg-[#E6EAF5]" />
            <div className="min-w-0 flex-1 space-y-2">
                <Skeleton className="h-4 w-3/4 bg-[#E6EAF5]" />
                <Skeleton className="h-5 w-32 bg-[#E6EAF5]" />
                <Skeleton className="h-3 w-40 bg-[#E6EAF5]" />
            </div>
            <div className="flex w-full flex-col gap-2 sm:w-auto sm:items-end">
                <Skeleton className="h-3 w-24 bg-[#E6EAF5]" />
                <div className="flex gap-2">
                    <Skeleton className="h-9 w-32 rounded-[10px] bg-[#E6EAF5]" />
                    <Skeleton className="size-9 rounded-full bg-[#E6EAF5]" />
                    <Skeleton className="size-9 rounded-full bg-[#E6EAF5]" />
                </div>
            </div>
        </li>
    );
}
