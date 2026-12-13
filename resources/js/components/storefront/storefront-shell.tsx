import type { ReactNode } from 'react';
import { StorefrontHeader } from '@/components/storefront/storefront-header';

export function StorefrontShell({ children }: { children: ReactNode }) {
    return (
        <div className="min-h-screen bg-kala-page text-kala-navy dark:bg-background dark:text-foreground">
            <StorefrontHeader />
            <main className="mx-auto max-w-5xl space-y-10 px-4 pt-5 pb-16 sm:pt-6">
                {children}
            </main>
        </div>
    );
}
