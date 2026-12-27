import { EmptyState } from '@/components/storefront/load-error';
import {
    ProductCard,
    ProductCardSkeleton,
} from '@/components/storefront/product-card';
import { cn } from '@/lib/utils';
import { useWishlistStatuses } from '@/lib/wishlist-status';
import type { PublicProduct } from '@/types';

const grid = 'grid grid-cols-2 gap-3 md:grid-cols-4 lg:grid-cols-6';

export function ProductGrid({
    products,
    emptyMessage = 'Chưa có sản phẩm nào.',
    className,
}: {
    products: PublicProduct[];
    emptyMessage?: string;
    className?: string;
}) {
    // Lấy trạng thái tim cho cả lưới một lần (không để từng card tự gọi API).
    const isWishlisted = useWishlistStatuses(
        products.map((product) => product.id),
    );

    if (products.length === 0) {
        return <EmptyState message={emptyMessage} />;
    }

    return (
        <ul className={cn(grid, className)}>
            {products.map((product) => (
                <li key={product.id}>
                    <ProductCard
                        product={product}
                        wishlisted={isWishlisted(product.id)}
                    />
                </li>
            ))}
        </ul>
    );
}

export function ProductGridSkeleton({
    count = 6,
    className,
}: {
    count?: number;
    className?: string;
}) {
    return (
        <div className={cn(grid, className)}>
            {Array.from({ length: count }, (_, i) => (
                <ProductCardSkeleton key={i} />
            ))}
        </div>
    );
}
