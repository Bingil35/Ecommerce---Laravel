import { ChevronLeft, ChevronRight } from 'lucide-react';
import { pageItems } from '@/lib/product-search';
import { cn } from '@/lib/utils';

const base =
    'inline-flex h-9 min-w-9 items-center justify-center rounded-full px-2 text-sm outline-none focus-visible:ring-2 focus-visible:ring-kala-blue disabled:pointer-events-none disabled:opacity-40';

/**
 * Phân trang số: Trước 1 … 4 5 6 … 20 Sau. Ẩn khi chỉ có một trang. disabled khóa mọi nút, ví dụ khi
 * đang tải lại dữ liệu mà số trang có thể đã đổi.
 */
export function Pagination({
    page,
    lastPage,
    onPage,
    disabled = false,
}: {
    page: number;
    lastPage: number;
    onPage: (page: number) => void;
    disabled?: boolean;
}) {
    if (lastPage <= 1) {
        return null;
    }

    return (
        <nav
            aria-label="Phân trang"
            aria-busy={disabled || undefined}
            className="flex justify-center pt-2"
        >
            <ul className="flex flex-wrap items-center justify-center gap-1">
                <li>
                    <button
                        type="button"
                        disabled={disabled || page <= 1}
                        onClick={() => onPage(page - 1)}
                        className={cn(
                            base,
                            'gap-1 pr-3 text-kala-navy hover:bg-kala-field',
                        )}
                    >
                        <ChevronLeft className="size-4" />
                        <span className="hidden sm:inline">Trước</span>
                        <span className="sr-only sm:hidden">Trang trước</span>
                    </button>
                </li>
                {pageItems(page, lastPage).map((item, i) => (
                    <li key={`${item}-${i}`}>
                        {item === '…' ? (
                            <span aria-hidden className="px-1 text-kala-muted">
                                …
                            </span>
                        ) : (
                            <button
                                type="button"
                                aria-current={
                                    item === page ? 'page' : undefined
                                }
                                aria-label={`Trang ${item}`}
                                disabled={disabled}
                                onClick={() => onPage(item)}
                                className={cn(
                                    base,
                                    item === page
                                        ? 'bg-kala-blue font-semibold text-white'
                                        : 'text-kala-navy hover:bg-kala-field',
                                )}
                            >
                                {item}
                            </button>
                        )}
                    </li>
                ))}
                <li>
                    <button
                        type="button"
                        disabled={disabled || page >= lastPage}
                        onClick={() => onPage(page + 1)}
                        className={cn(
                            base,
                            'gap-1 pl-3 text-kala-navy hover:bg-kala-field',
                        )}
                    >
                        <span className="hidden sm:inline">Sau</span>
                        <span className="sr-only sm:hidden">Trang sau</span>
                        <ChevronRight className="size-4" />
                    </button>
                </li>
            </ul>
        </nav>
    );
}
