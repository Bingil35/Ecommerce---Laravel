import { LayoutGrid, Tag } from 'lucide-react';
import type { KeyboardEvent, ReactNode } from 'react';
import { formatNumber } from '@/lib/storefront';
import { cn } from '@/lib/utils';
import type { WishlistCategory } from '@/lib/wishlist-api';

/**
 * Tab "Tất cả" và một tab cho mỗi danh mục trong wishlist, kèm số lượng (tính trên cả danh sách,
 * không theo bộ lọc). Mũi tên trái/phải chuyển tab như role="tablist".
 */
export function CategoryTabs({
    categories,
    totalAll,
    selected,
    onSelect,
}: {
    categories: WishlistCategory[];
    totalAll: number;
    selected: string | null;
    onSelect: (categoryId: string | null) => void;
}) {
    const tabs: {
        id: string | null;
        label: string;
        count: number;
        icon: ReactNode;
    }[] = [
        {
            id: null,
            label: 'Tất cả',
            count: totalAll,
            icon: <LayoutGrid className="size-4" />,
        },
        ...categories.map((category) => ({
            id: category.id,
            label: category.name,
            count: category.count,
            icon: <Tag className="size-4" />,
        })),
    ];
    // Danh mục trong URL không còn trong wishlist: không tab nào được chọn thì coi như "Tất cả" để còn focus.
    const current = tabs.some((tab) => tab.id === selected) ? selected : null;

    const onKeyDown = (event: KeyboardEvent<HTMLDivElement>) => {
        const index = tabs.findIndex((tab) => tab.id === current);
        const step =
            event.key === 'ArrowRight' ? 1 : event.key === 'ArrowLeft' ? -1 : 0;
        if (step === 0) {
            return;
        }
        event.preventDefault();
        const next = tabs[(index + step + tabs.length) % tabs.length];
        onSelect(next.id);
        event.currentTarget
            .querySelector<HTMLButtonElement>(
                `[data-tab="${next.id ?? 'all'}"]`,
            )
            ?.focus();
    };

    return (
        <div
            role="tablist"
            aria-label="Danh mục"
            onKeyDown={onKeyDown}
            className="-mx-4 flex [scrollbar-width:none] gap-2 overflow-x-auto px-4 pb-1 sm:mx-0 sm:flex-wrap sm:px-0 [&::-webkit-scrollbar]:hidden"
        >
            {tabs.map((tab) => {
                const active = tab.id === current;

                return (
                    <button
                        key={tab.id ?? 'all'}
                        type="button"
                        role="tab"
                        data-tab={tab.id ?? 'all'}
                        aria-selected={active}
                        tabIndex={active ? 0 : -1}
                        onClick={() => onSelect(tab.id)}
                        className={cn(
                            'inline-flex h-9 shrink-0 items-center gap-1.5 rounded-xl border px-3.5 text-sm font-medium whitespace-nowrap outline-none focus-visible:ring-2 focus-visible:ring-kala-blue focus-visible:ring-offset-1',
                            active
                                ? 'border-kala-blue bg-kala-blue text-white shadow-sm'
                                : 'border-kala-field-border bg-white text-kala-navy hover:bg-kala-field',
                        )}
                    >
                        {tab.icon}
                        {tab.label}
                        <span
                            className={
                                active ? 'text-white/90' : 'text-kala-muted'
                            }
                        >
                            ({formatNumber(tab.count)})
                        </span>
                    </button>
                );
            })}
        </div>
    );
}
