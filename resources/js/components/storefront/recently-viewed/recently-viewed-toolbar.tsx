import { ChevronDown, Search, X } from 'lucide-react';
import { useEffect, useRef, useState } from 'react';
import type { FormEvent } from 'react';
import { RECENTLY_VIEWED_SORTS } from '@/lib/recently-viewed-api';
import type {
    RecentlyViewedQuery,
    RecentlyViewedSort,
} from '@/lib/recently-viewed-api';
import { cn } from '@/lib/utils';

const SEARCH_DEBOUNCE_MS = 400;

const CONTROL =
    'h-10 rounded-xl border border-[#E2E8F5] bg-white text-sm text-kala-navy outline-none transition-colors focus-visible:border-kala-blue focus-visible:ring-2 focus-visible:ring-kala-blue-ring';

/** Ô tìm kiếm (debounce 400ms) và dropdown sắp xếp của trang "Sản phẩm đã xem". */
export function RecentlyViewedToolbar({
    query,
    onChange,
}: {
    query: RecentlyViewedQuery;
    onChange: (patch: Partial<RecentlyViewedQuery>) => void;
}) {
    return (
        <div className="flex flex-col gap-2 sm:flex-row sm:items-center">
            <SearchInput value={query.q} onSearch={(q) => onChange({ q })} />
            <label className="relative sm:w-52">
                <span className="sr-only">Sắp xếp</span>
                <select
                    value={query.sort}
                    onChange={(event) =>
                        onChange({
                            sort: event.target.value as RecentlyViewedSort,
                        })
                    }
                    className={cn(
                        CONTROL,
                        'w-full cursor-pointer appearance-none pr-9 pl-3.5 font-medium',
                    )}
                >
                    {RECENTLY_VIEWED_SORTS.map((option) => (
                        <option key={option.value} value={option.value}>
                            {option.label}
                        </option>
                    ))}
                </select>
                <ChevronDown
                    aria-hidden
                    className="pointer-events-none absolute top-1/2 right-3 size-4 -translate-y-1/2 text-kala-muted"
                />
            </label>
        </div>
    );
}

/**
 * Ô tìm kiếm giữ chữ đang gõ ở state riêng, chỉ báo lên sau 400ms ngừng gõ (hoặc khi Enter).
 * Giá trị từ URL đổi (Back, "Xóa bộ lọc") thì đồng bộ lại ô nhập.
 */
function SearchInput({
    value,
    onSearch,
}: {
    value: string;
    onSearch: (q: string) => void;
}) {
    const [text, setText] = useState(value);
    const [synced, setSynced] = useState(value);
    if (value !== synced) {
        setSynced(value);
        setText(value);
    }
    const latest = useRef(onSearch);
    useEffect(() => {
        latest.current = onSearch;
    });

    useEffect(() => {
        if (text.trim() === value.trim()) {
            return;
        }
        const timer = window.setTimeout(
            () => latest.current(text.trim()),
            SEARCH_DEBOUNCE_MS,
        );

        return () => window.clearTimeout(timer);
    }, [text, value]);

    const submit = (event: FormEvent) => {
        event.preventDefault();
        if (text.trim() !== value.trim()) {
            onSearch(text.trim());
        }
    };

    return (
        <form role="search" onSubmit={submit} className="relative flex-1">
            <Search
                aria-hidden
                className="pointer-events-none absolute top-1/2 left-3.5 size-4 -translate-y-1/2 text-kala-muted"
            />
            <input
                type="search"
                value={text}
                maxLength={100}
                onChange={(event) => setText(event.target.value)}
                placeholder="Tìm trong sản phẩm đã xem..."
                aria-label="Tìm trong sản phẩm đã xem"
                className={cn(
                    CONTROL,
                    'w-full pr-9 pl-10 placeholder:text-kala-muted/80 [&::-webkit-search-cancel-button]:hidden',
                )}
            />
            {text !== '' && (
                <button
                    type="button"
                    onClick={() => {
                        setText('');
                        onSearch('');
                    }}
                    aria-label="Xóa từ khóa"
                    className="absolute top-1/2 right-2 flex size-6 -translate-y-1/2 items-center justify-center rounded-full text-kala-muted outline-none hover:bg-kala-field focus-visible:ring-2 focus-visible:ring-kala-blue"
                >
                    <X className="size-3.5" />
                </button>
            )}
        </form>
    );
}
