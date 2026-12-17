import { useLayoutEffect } from 'react';
import type { ReactNode } from 'react';
import { StorefrontHeader } from '@/components/storefront/storefront-header';
import { setLightOnly } from '@/hooks/use-appearance';

export function StorefrontShell({ children }: { children: ReactNode }) {
    useLayoutEffect(() => {
        setLightOnly(true);

        return () => setLightOnly(false);
    }, []);

    return (
        <div className="min-h-screen bg-kala-page text-kala-navy">
            <StorefrontHeader />
            <main className="mx-auto max-w-5xl space-y-10 px-4 pt-5 pb-16 sm:pt-6">
                {children}
            </main>
        </div>
    );
}
