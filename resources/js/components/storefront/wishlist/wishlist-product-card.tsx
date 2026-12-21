import { Link } from '@inertiajs/react';
import { Flame, ImageOff, Star } from 'lucide-react';
import { useState } from 'react';
import { WishlistButton } from '@/components/storefront/wishlist-button';
import { discountPercent, formatNumber, formatPrice } from '@/lib/storefront';
import { cn } from '@/lib/utils';
import type { WishlistItem } from '@/lib/wishlist-api';
import { show } from '@/routes/products';

/**
 * Card sản phẩm của trang yêu thích: cả card dẫn tới trang chi tiết (trừ nút tim). Nút tim ở chế độ
 * controlled, luôn bật; bỏ thành công thì gọi onRemoved để trang gỡ card và hiện "Hoàn tác".
 */
export function WishlistProductCard({
    item,
    onRemoved,
}: {
    item: WishlistItem;
    onRemoved: (item: WishlistItem) => void;
}) {
    const discount = discountPercent(item.price, item.comparePrice);
    // Ảnh hỏng thì đổi sang khung placeholder đúng một lần, không tải lại để tránh lặp vô hạn.
    const [imageFailed, setImageFailed] = useState(false);
    const inStock = item.availableStock > 0;
    const rated = item.ratingCount > 0;

    return (
        <article className="group relative flex h-full flex-col overflow-hidden rounded-xl border border-kala-field-border/70 bg-white transition-shadow hover:shadow-md">
            <div className="relative aspect-square overflow-hidden bg-kala-panel">
                {item.thumbnailUrl && !imageFailed ? (
                    <img
                        src={item.thumbnailUrl}
                        alt={item.name}
                        loading="lazy"
                        onError={() => setImageFailed(true)}
                        className={cn(
                            'size-full object-cover transition-opacity',
                            !inStock && 'opacity-50',
                        )}
                    />
                ) : (
                    <span
                        aria-hidden
                        className={cn(
                            'flex size-full items-center justify-center text-kala-muted/60',
                            !inStock && 'opacity-50',
                        )}
                    >
                        <ImageOff className="size-10" strokeWidth={1.5} />
                    </span>
                )}
                {item.isFeatured && (
                    <span
                        title="Sản phẩm nổi bật"
                        className="absolute top-2 left-2 flex size-7 items-center justify-center rounded-full bg-orange-50 shadow-sm"
                    >
                        <Flame className="size-4 fill-orange-500 text-orange-500" />
                        <span className="sr-only">Sản phẩm nổi bật</span>
                    </span>
                )}
                <WishlistButton
                    productId={item.id}
                    active
                    onChange={(next) => {
                        if (!next) {
                            onRemoved(item);
                        }
                    }}
                    className="absolute top-2 right-2 z-10"
                />
                {discount !== null && (
                    <span className="absolute bottom-2 left-2 rounded bg-rose-100 px-1.5 py-0.5 text-[11px] font-semibold text-rose-600">
                        -{discount}%
                    </span>
                )}
            </div>
            <div className="flex flex-1 flex-col gap-2 p-2.5 sm:p-3">
                <h3 className="line-clamp-2 min-h-10 text-[13px] leading-5 text-kala-navy sm:text-sm">
                    <Link
                        href={show(item.slug)}
                        className="outline-none after:absolute after:inset-0 after:rounded-xl focus-visible:after:ring-2 focus-visible:after:ring-kala-blue"
                    >
                        {item.name}
                    </Link>
                </h3>
                <p className="flex flex-wrap items-baseline gap-x-1 whitespace-nowrap">
                    <span className="text-sm font-bold text-kala-blue">
                        {formatPrice(item.price)}
                    </span>
                    {discount !== null && item.comparePrice && (
                        <del className="text-[10px] text-muted-foreground">
                            {formatPrice(item.comparePrice)}
                        </del>
                    )}
                </p>
                <div className="mt-auto flex items-center justify-between gap-1 text-[11px] whitespace-nowrap text-kala-muted">
                    <span className="flex items-center gap-1">
                        <Star className="size-3 fill-amber-400 text-amber-400" />
                        {rated
                            ? `${Number(item.ratingAverage).toFixed(1)} (${formatNumber(item.ratingCount)})`
                            : '0.0'}
                        <span className="sr-only">
                            {rated
                                ? ` điểm, ${item.ratingCount} lượt đánh giá`
                                : ' (chưa có đánh giá)'}
                        </span>
                    </span>
                    <span
                        className={
                            inStock ? undefined : 'font-medium text-rose-500'
                        }
                    >
                        {inStock
                            ? `Còn ${formatNumber(item.availableStock)}`
                            : 'Hết hàng'}
                    </span>
                </div>
            </div>
        </article>
    );
}
