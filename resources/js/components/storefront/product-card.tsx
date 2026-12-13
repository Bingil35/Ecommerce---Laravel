import { Link } from '@inertiajs/react';
import { Flame, Heart, Star } from 'lucide-react';
import { useState } from 'react';
import { Skeleton } from '@/components/ui/skeleton';
import { discountPercent, formatNumber, formatPrice } from '@/lib/storefront';
import { products } from '@/routes';
import type { PublicProduct } from '@/types';

/** Chưa có trang chi tiết sản phẩm: tạm dẫn về danh sách cùng danh mục, nếu không có thì cùng shop. */
function productHref(product: PublicProduct) {
    return products({
        query: product.category
            ? { category: product.category.slug }
            : { shop: product.shop.slug },
    });
}

export function ProductCard({ product }: { product: PublicProduct }) {
    const discount = discountPercent(product.price, product.comparePrice);
    // Ảnh hỏng thì đổi sang khung chữ đúng một lần, không tải lại để tránh lặp vô hạn.
    const [imageFailed, setImageFailed] = useState(false);
    const inStock = product.availableStock > 0;

    return (
        <article className="group relative flex h-full flex-col overflow-hidden rounded-xl border border-kala-field-border/70 bg-white transition-shadow hover:shadow-md">
            <div className="relative aspect-square overflow-hidden bg-muted">
                {product.thumbnailUrl && !imageFailed ? (
                    <img
                        src={product.thumbnailUrl}
                        alt={product.name}
                        loading="lazy"
                        onError={() => setImageFailed(true)}
                        className="size-full object-cover"
                    />
                ) : (
                    <span
                        aria-hidden
                        className="flex size-full items-center justify-center p-3 text-center text-base font-medium text-muted-foreground"
                    >
                        <span className="line-clamp-3">{product.name}</span>
                    </span>
                )}
                {product.isFeatured && (
                    <span
                        title="Sản phẩm nổi bật"
                        className="absolute top-2 left-2 flex size-7 items-center justify-center rounded-full bg-white shadow-sm"
                    >
                        <Flame className="size-4 fill-orange-500 text-orange-500" />
                        <span className="sr-only">Sản phẩm nổi bật</span>
                    </span>
                )}
                {/* Yêu thích thuộc story khác: chưa gọi API. */}
                <button
                    type="button"
                    aria-label="Thêm vào yêu thích"
                    className="absolute top-2 right-2 z-10 flex size-8 items-center justify-center rounded-full bg-white text-kala-navy shadow-sm outline-none hover:text-red-500 focus-visible:ring-2 focus-visible:ring-kala-blue"
                >
                    <Heart className="size-4" />
                </button>
                {discount !== null && (
                    <span className="absolute bottom-2 left-2 rounded bg-rose-100 px-1.5 py-0.5 text-[11px] font-semibold text-rose-600">
                        -{discount}%
                    </span>
                )}
            </div>
            <div className="flex flex-1 flex-col gap-2 p-2.5 sm:p-3">
                <h3 className="line-clamp-2 min-h-10 text-[13px] leading-5 text-kala-navy sm:text-sm">
                    <Link
                        href={productHref(product)}
                        className="outline-none after:absolute after:inset-0 after:rounded-xl focus-visible:after:ring-2 focus-visible:after:ring-kala-blue"
                    >
                        {product.name}
                    </Link>
                </h3>
                <p className="flex flex-wrap items-baseline gap-x-1 whitespace-nowrap">
                    <span className="text-sm font-bold text-kala-blue">
                        {formatPrice(product.price)}
                    </span>
                    {discount !== null && product.comparePrice && (
                        <del className="text-[10px] text-muted-foreground">
                            {formatPrice(product.comparePrice)}
                        </del>
                    )}
                </p>
                <div className="mt-auto flex items-center justify-between gap-1 text-[11px] whitespace-nowrap text-kala-muted">
                    {product.ratingCount > 0 ? (
                        <span className="flex items-center gap-1">
                            <Star className="size-3 fill-amber-400 text-amber-400" />
                            {Number(product.ratingAverage).toFixed(1)} (
                            {product.ratingCount})
                        </span>
                    ) : (
                        <span>Chưa có đánh giá</span>
                    )}
                    <span
                        className={
                            inStock ? undefined : 'font-medium text-rose-600'
                        }
                    >
                        {inStock
                            ? `Còn ${formatNumber(product.availableStock)}`
                            : 'Hết hàng'}
                    </span>
                </div>
            </div>
        </article>
    );
}

export function ProductCardSkeleton() {
    return (
        <div
            aria-hidden
            className="overflow-hidden rounded-xl border border-kala-field-border/70 bg-white"
        >
            <Skeleton className="aspect-square rounded-none" />
            <div className="space-y-2 p-3">
                <Skeleton className="h-4 w-full" />
                <Skeleton className="h-4 w-2/3" />
                <Skeleton className="h-5 w-1/2" />
                <Skeleton className="h-3 w-full" />
            </div>
        </div>
    );
}
