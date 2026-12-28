import { Head } from '@inertiajs/react';
import { FlashSaleSection } from '@/components/storefront/flash-sales';
import { StorefrontShell } from '@/components/storefront/storefront-shell';

export default function FlashSales() {
    return (
        <>
            <Head title="Flash Sale" />
            <StorefrontShell>
                <FlashSaleSection />
            </StorefrontShell>
        </>
    );
}
