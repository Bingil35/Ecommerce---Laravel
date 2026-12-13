import { Head } from '@inertiajs/react';
import ProductReviews from '@/components/admin/product-reviews';
import type { PendingProduct } from '@/components/admin/product-reviews';
import ManagementFilters from '@/components/admin/management-filters';
import type { InventoryPage } from '@/components/inventory/pagination';
import { useAdminFeedback } from '@/hooks/use-admin-feedback';
import { index } from '@/routes/admin/product-reviews';
import type { Filters } from '@/types/admin-management';

export default function Reviews({
    products,
    filters,
}: {
    products: InventoryPage<PendingProduct>;
    filters: Filters;
}) {
    useAdminFeedback();
    return (
        <main className="min-w-0 space-y-6 p-4 md:p-6">
            <Head title="Duyệt sản phẩm" />
            <h1 className="text-2xl font-semibold">Sản phẩm chờ duyệt</h1>
            <ManagementFilters
                url={index.url()}
                filters={filters}
                placeholder="Nhập tên sản phẩm hoặc cửa hàng"
            />
            <ProductReviews
                key={products.data
                    .map((product) => `${product.id}:${product.revision}`)
                    .join('|')}
                products={products}
            />
        </main>
    );
}
