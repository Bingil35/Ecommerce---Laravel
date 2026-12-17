import { SHOP_STATUS_LABELS } from '@/lib/shop';
import { cn } from '@/lib/utils';
import type { ShopStatus } from '@/types';

const styles: Record<ShopStatus, string> = {
    PENDING:
        'bg-amber-100 text-amber-800 dark:bg-amber-950 dark:text-amber-200',
    ACTIVE: 'bg-emerald-50 text-emerald-700 dark:bg-emerald-950 dark:text-emerald-200',
    REJECTED: 'bg-red-50 text-red-700 dark:bg-red-950 dark:text-red-200',
    PAUSED: 'bg-amber-100 text-amber-800 dark:bg-amber-950 dark:text-amber-200',
    SUSPENDED: 'bg-red-50 text-red-700 dark:bg-red-950 dark:text-red-200',
    CLOSED: 'bg-slate-100 text-slate-700 dark:bg-slate-800 dark:text-slate-200',
};

export function ShopStatusBadge({ status }: { status: ShopStatus }) {
    return (
        <span
            className={cn(
                'inline-flex items-center rounded-full px-2.5 py-1 text-xs font-medium',
                styles[status],
            )}
        >
            {SHOP_STATUS_LABELS[status]}
        </span>
    );
}
