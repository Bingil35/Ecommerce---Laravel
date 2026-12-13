import { EmptyState } from '@/components/storefront/load-error';
import {
    ProductCard,
    ProductCardSkeleton,
} from '@/components/storefront/product-card';
import type { PublicProduct } from '@/types';

const grid = 'grid grid-cols-2 gap-3 md:grid-cols-4 lg:grid-cols-6';

export function ProductGrid({
    products,
    emptyMessage = 'Chưa có sản phẩm nào.',
}: {
    products: PublicProduct[];
    emptyMessage?: string;
}) {
    if (products.length === 0) {
        return <EmptyState message={emptyMessage} />;
    }

    return (
        <ul className={grid}>
            {products.map((product) => (
                <li key={product.id}>
                    <ProductCard product={product} />
                </li>
            ))}
        </ul>
    );
}

export function ProductGridSkeleton({ count = 6 }: { count?: number }) {
    return (
        <div className={grid}>
            {Array.from({ length: count }, (_, i) => (
                <ProductCardSkeleton key={i} />
            ))}
        </div>
    );
}
