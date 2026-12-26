import { ChevronDown, Search, SlidersHorizontal, X } from 'lucide-react';
import { useEffect, useId, useRef, useState } from 'react';
import type { FormEvent } from 'react';
import { Checkbox } from '@/components/ui/checkbox';
import {
    comparePrices,
    MAX_PRICE_FRACTION_DIGITS,
    MAX_PRICE_INTEGER_DIGITS,
    normalizePrice,
} from '@/lib/price-input';
import { cn } from '@/lib/utils';
import { activeWishlistFilters, WISHLIST_SORTS } from '@/lib/wishlist-api';
import type { WishlistQuery, WishlistSort } from '@/lib/wishlist-api';

const SEARCH_DEBOUNCE_MS = 400;

const CONTROL =
    'h-10 rounded-xl border border-kala-field-border bg-white text-sm text-kala-navy outline-none transition-colors focus-visible:border-kala-blue focus-visible:ring-2 focus-visible:ring-kala-blue-ring';

type Patch = Partial<Omit<WishlistQuery, 'page'>>;

/** Ô tìm kiếm (debounce), sắp xếp và nút "Bộ lọc" của trang yêu thích. */
export function WishlistToolbar({
    query,
    onChange,
    priceError,
}: {
    query: WishlistQuery;
    onChange: (patch: Patch) => void;
    /** Lỗi 422 của khoảng giá từ API, hiện trong popover. */
    priceError?: string;
}) {
    return (
        <div className="flex flex-col gap-2 sm:flex-row sm:items-center">
            <SearchInput value={query.q} onSearch={(q) => onChange({ q })} />
            <div className="flex gap-2">
                <label className="relative flex-1 sm:flex-none">
                    <span className="sr-only">Sắp xếp</span>
                    <select
                        value={query.sort}
                        onChange={(event) =>
                            onChange({
                                sort: event.target.value as WishlistSort,
                            })
                        }
                        className={cn(
                            CONTROL,
                            'w-full cursor-pointer appearance-none pr-9 pl-3.5 font-medium sm:w-48',
                        )}
                    >
                        {WISHLIST_SORTS.map((option) => (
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
                <FilterPopover
                    query={query}
                    onApply={onChange}
                    priceError={priceError}
                />
            </div>
        </div>
    );
}

/**
 * Ô tìm kiếm giữ chữ đang gõ ở state riêng, chỉ báo lên sau 400ms ngừng gõ (hoặc khi Enter).
 * Giá trị từ URL đổi (Back/Xóa bộ lọc) thì đồng bộ lại ô nhập.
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
                placeholder="Tìm trong danh sách yêu thích..."
                aria-label="Tìm trong danh sách yêu thích"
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

/**
 * Popover "Bộ lọc": khoảng giá và chỉ hiện sản phẩm còn hàng. Nháp trong popover chỉ áp dụng khi bấm
 * "Áp dụng"; "Đặt lại" bỏ cả hai bộ lọc. Đóng bằng Esc hoặc bấm ra ngoài; nút hiện số bộ lọc đang bật.
 */
function FilterPopover({
    query,
    onApply,
    priceError,
}: {
    query: WishlistQuery;
    onApply: (patch: Patch) => void;
    priceError?: string;
}) {
    const [open, setOpen] = useState(false);
    const [draft, setDraft] = useState({
        priceFrom: query.priceFrom,
        priceTo: query.priceTo,
        inStock: query.inStock,
    });
    const [localError, setLocalError] = useState<string | null>(null);
    const rootRef = useRef<HTMLDivElement>(null);
    const triggerRef = useRef<HTMLButtonElement>(null);
    const panelId = useId();
    const count = activeWishlistFilters(query);
    const error = localError ?? priceError ?? null;

    // Mở bằng lỗi giá từ API thì vẫn hiện bảng để người dùng sửa.
    const [shownError, setShownError] = useState(priceError);
    if (priceError !== shownError) {
        setShownError(priceError);
        if (priceError) {
            setOpen(true);
        }
    }

    const openPanel = () => {
        setDraft({
            priceFrom: query.priceFrom,
            priceTo: query.priceTo,
            inStock: query.inStock,
        });
        setLocalError(null);
        setOpen(true);
    };
    const close = () => {
        setOpen(false);
        triggerRef.current?.focus();
    };

    useEffect(() => {
        if (!open) {
            return;
        }
        const onPointer = (event: PointerEvent) => {
            if (!rootRef.current?.contains(event.target as Node)) {
                setOpen(false);
            }
        };
        const onKey = (event: KeyboardEvent) => {
            if (event.key === 'Escape') {
                setOpen(false);
                triggerRef.current?.focus();
            }
        };
        document.addEventListener('pointerdown', onPointer);
        document.addEventListener('keydown', onKey);

        return () => {
            document.removeEventListener('pointerdown', onPointer);
            document.removeEventListener('keydown', onKey);
        };
    }, [open]);

    const apply = (event: FormEvent<HTMLFormElement>) => {
        event.preventDefault();
        // Ô số rỗng giá trị khi trình duyệt không đọc được chữ đã gõ (ví dụ "1e"): báo lỗi, không bỏ qua.
        const unreadable = ['priceFrom', 'priceTo'].some((name) => {
            const input = event.currentTarget.elements.namedItem(name);

            return input instanceof HTMLInputElement && input.validity.badInput;
        });
        // Chuẩn hóa chính xác trước khi ghi vào URL ('1e5' thành '100000'); không biểu diễn chính xác được
        // trong phạm vi hỗ trợ (như '1e-999') thì báo lỗi, không làm tròn rồi áp dụng.
        const from = normalizePrice(draft.priceFrom);
        const to = normalizePrice(draft.priceTo);
        if (unreadable || from === null || to === null) {
            setLocalError(
                `Giá phải là số không âm (ví dụ 199500), tối đa ${MAX_PRICE_INTEGER_DIGITS} chữ số phần nguyên và ${MAX_PRICE_FRACTION_DIGITS} chữ số thập phân.`,
            );

            return;
        }
        if (from !== '' && to !== '' && comparePrices(from, to) > 0) {
            setLocalError('Giá đến phải lớn hơn hoặc bằng giá từ.');

            return;
        }
        onApply({ priceFrom: from, priceTo: to, inStock: draft.inStock });
        close();
    };
    const reset = () => {
        onApply({ priceFrom: '', priceTo: '', inStock: false });
        close();
    };
    const priceInput = (key: 'priceFrom' | 'priceTo', label: string) => (
        <label className="flex-1 space-y-1">
            <span className="text-xs text-kala-muted">{label}</span>
            <input
                type="number"
                name={key}
                inputMode="decimal"
                min={0}
                step="any"
                value={draft[key]}
                onChange={(event) => {
                    setLocalError(null);
                    setDraft({ ...draft, [key]: event.target.value });
                }}
                placeholder="0"
                aria-invalid={error !== null}
                className={cn(CONTROL, 'h-9 w-full px-3')}
            />
        </label>
    );

    return (
        <div ref={rootRef} className="relative">
            <button
                ref={triggerRef}
                type="button"
                onClick={() => (open ? close() : openPanel())}
                aria-expanded={open}
                aria-controls={panelId}
                className={cn(
                    CONTROL,
                    'relative inline-flex items-center gap-2 px-4 font-medium hover:bg-kala-field',
                    count > 0 && 'border-kala-blue text-kala-blue',
                )}
            >
                <SlidersHorizontal className="size-4" />
                Bộ lọc
                {count > 0 && (
                    <span className="flex size-5 items-center justify-center rounded-full bg-kala-blue text-[11px] font-semibold text-white">
                        {count}
                        <span className="sr-only"> bộ lọc đang bật</span>
                    </span>
                )}
            </button>
            {open && (
                <form
                    id={panelId}
                    role="dialog"
                    aria-label="Bộ lọc"
                    onSubmit={apply}
                    className="absolute right-0 z-30 mt-2 w-72 space-y-4 rounded-xl border border-kala-field-border bg-white p-4 shadow-lg"
                >
                    <fieldset className="space-y-2">
                        <legend className="mb-2 text-sm font-semibold text-kala-navy">
                            Khoảng giá (₫)
                        </legend>
                        <div className="flex items-end gap-2">
                            {priceInput('priceFrom', 'Từ')}
                            <span aria-hidden className="pb-2 text-kala-muted">
                                –
                            </span>
                            {priceInput('priceTo', 'Đến')}
                        </div>
                        {error && (
                            <p role="alert" className="text-xs text-rose-600">
                                {error}
                            </p>
                        )}
                    </fieldset>
                    <label className="flex cursor-pointer items-center gap-2 text-sm text-kala-navy">
                        <Checkbox
                            checked={draft.inStock}
                            onCheckedChange={(checked) =>
                                setDraft({
                                    ...draft,
                                    inStock: checked === true,
                                })
                            }
                        />
                        Chỉ hiện sản phẩm còn hàng
                    </label>
                    <div className="flex gap-2">
                        <button
                            type="button"
                            onClick={reset}
                            className="h-9 flex-1 rounded-full border border-kala-field-border text-sm font-medium text-kala-navy outline-none hover:bg-kala-field focus-visible:ring-2 focus-visible:ring-kala-blue"
                        >
                            Đặt lại
                        </button>
                        <button
                            type="submit"
                            className="h-9 flex-1 rounded-full bg-kala-blue text-sm font-medium text-white outline-none hover:bg-kala-blue-hover focus-visible:ring-2 focus-visible:ring-kala-blue-ring"
                        >
                            Áp dụng
                        </button>
                    </div>
                </form>
            )}
        </div>
    );
}
