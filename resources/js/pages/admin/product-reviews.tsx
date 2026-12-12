import { Head } from '@inertiajs/react';
import ProductList from '@/components/products/product-list';
import type { ProductPage } from '@/components/products/product-list';

export default function Reviews({ products }: { products: ProductPage }) {
    return (
        <main className="min-w-0 space-y-6 p-4 md:p-6">
            <Head title="Duyệt sản phẩm" />
            <h1 className="text-2xl font-semibold">Sản phẩm chờ duyệt</h1>
            <ProductList products={products} review />
        </main>
    );
}
