import { Link } from '@inertiajs/react';
import { useCallback, useEffect, useState } from 'react';
import type { ReactNode } from 'react';
import { StorefrontShell } from '@/components/storefront/storefront-shell';
import { cartRequest, errorMessage } from '@/lib/cart-api';

export const field =
    'w-full rounded border border-kala-field-border bg-white p-2 text-sm';
export const action =
    'rounded bg-kala-blue px-4 py-2 text-sm text-white disabled:opacity-50';

export function CommerceShell({
    title,
    children,
}: {
    title: string;
    children: ReactNode;
}) {
    return (
        <StorefrontShell>
            <nav className="mb-5 flex flex-wrap gap-4 text-sm text-kala-blue">
                <Link href="/orders">Đơn mua</Link>
                <Link href="/cart">Giỏ hàng</Link>
                <Link href="/kala-xu">Kala Xu</Link>
            </nav>
            <h1 className="mb-5 text-2xl font-bold">{title}</h1>
            {children}
        </StorefrontShell>
    );
}

export type Page<T> = { data: T[]; current_page: number; last_page: number };
export function useCommerce<T>(url: string) {
    const [data, setData] = useState<T | null>(null);
    const [error, setError] = useState('');
    const load = useCallback(async () => {
        try {
            setData(await cartRequest<T>(url));
            setError('');
        } catch (caught) {
            setError(errorMessage(caught));
        }
    }, [url]);
    useEffect(() => {
        void load();
    }, [load]);
    return { data, error, load, setData };
}

export function Pager({
    page,
    last,
    onPage,
}: {
    page: number;
    last: number;
    onPage: (page: number) => void;
}) {
    return (
        <div className="my-4 flex items-center gap-4">
            <button
                type="button"
                disabled={page <= 1}
                className={action}
                onClick={() => onPage(page - 1)}
            >
                Trước
            </button>
            <span>
                {page} / {last}
            </span>
            <button
                type="button"
                disabled={page >= last}
                className={action}
                onClick={() => onPage(page + 1)}
            >
                Sau
            </button>
        </div>
    );
}
