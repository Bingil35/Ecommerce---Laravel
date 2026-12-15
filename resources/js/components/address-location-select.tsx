import { Check, ChevronDown, Search } from 'lucide-react';
import { useId, useMemo, useState } from 'react';
import { Input } from '@/components/ui/input';
import { cn } from '@/lib/utils';

type Option = { value: string; label: string };

const normalize = (value: string) =>
    value
        .normalize('NFD')
        .replace(/[\u0300-\u036f]/g, '')
        .replace(/đ/gi, 'd')
        .toLocaleLowerCase('vi');

export default function AddressLocationSelect({
    id,
    value,
    options,
    onChange,
    open,
    onOpenChange,
    placeholder,
    disabled,
    invalid,
    describedBy,
}: {
    id: string;
    value: string;
    options: Option[];
    onChange: (value: string) => void;
    open: boolean;
    onOpenChange: (open: boolean) => void;
    placeholder: string;
    disabled?: boolean;
    invalid?: boolean;
    describedBy?: string;
}) {
    const listId = useId();
    const [query, setQuery] = useState('');
    const [activeIndex, setActiveIndex] = useState(0);
    const selected = options.find((option) => option.value === value);
    const filtered = useMemo(
        () =>
            options.filter((option) =>
                normalize(option.label).includes(normalize(query.trim())),
            ),
        [options, query],
    );

    const startSearch = () => {
        setQuery('');
        setActiveIndex(0);
        onOpenChange(true);
    };
    const select = (option: Option) => {
        onChange(option.value);
        onOpenChange(false);
    };

    return (
        <div
            className="relative min-w-0"
            onBlur={(event) => {
                if (!event.currentTarget.contains(event.relatedTarget))
                    onOpenChange(false);
            }}
        >
            <div className="relative">
                <Input
                    id={id}
                    role="combobox"
                    aria-expanded={open}
                    aria-controls={listId}
                    aria-autocomplete="list"
                    aria-activedescendant={
                        open && filtered[activeIndex]
                            ? `${listId}-${activeIndex}`
                            : undefined
                    }
                    aria-required="true"
                    aria-invalid={invalid || undefined}
                    aria-describedby={describedBy}
                    autoComplete="off"
                    disabled={disabled}
                    placeholder={open ? 'Nhập tên để tìm kiếm…' : placeholder}
                    value={open ? query : (selected?.label ?? '')}
                    className="h-11 rounded-xl pr-9"
                    onFocus={startSearch}
                    onClick={() => {
                        if (!open) startSearch();
                    }}
                    onChange={(event) => {
                        setQuery(event.target.value);
                        setActiveIndex(0);
                        onOpenChange(true);
                    }}
                    onKeyDown={(event) => {
                        if (event.key === 'Escape' && open) {
                            event.preventDefault();
                            event.stopPropagation();
                            onOpenChange(false);
                        }
                        if (
                            event.key === 'ArrowDown' ||
                            event.key === 'ArrowUp'
                        ) {
                            event.preventDefault();
                            if (!open) {
                                startSearch();
                                return;
                            }
                            const next = Math.max(
                                0,
                                Math.min(
                                    filtered.length - 1,
                                    activeIndex +
                                        (event.key === 'ArrowDown' ? 1 : -1),
                                ),
                            );
                            setActiveIndex(next);
                            document
                                .getElementById(`${listId}-${next}`)
                                ?.scrollIntoView({ block: 'nearest' });
                        }
                        if (event.key === 'Enter' && open) {
                            event.preventDefault();
                            if (filtered[activeIndex])
                                select(filtered[activeIndex]);
                        }
                    }}
                />
                <span
                    className="pointer-events-none absolute top-1/2 right-3 -translate-y-1/2 text-slate-400"
                    aria-hidden="true"
                >
                    {open ? (
                        <Search className="size-4" />
                    ) : (
                        <ChevronDown className="size-4" />
                    )}
                </span>
            </div>
            {open && !disabled && (
                <div
                    id={listId}
                    role="listbox"
                    aria-label={placeholder}
                    className="absolute inset-x-0 top-full z-10 mt-1 max-h-52 overflow-y-auto rounded-xl border border-slate-200 bg-white p-1 shadow-lg dark:border-slate-700 dark:bg-slate-900"
                >
                    {filtered.length ? (
                        filtered.map((option, index) => (
                            <button
                                type="button"
                                tabIndex={-1}
                                key={option.value}
                                id={`${listId}-${index}`}
                                role="option"
                                aria-selected={option.value === value}
                                onMouseDown={(event) => event.preventDefault()}
                                onMouseMove={() => setActiveIndex(index)}
                                onClick={() => select(option)}
                                className={cn(
                                    'flex w-full cursor-pointer items-center justify-between gap-2 rounded-lg px-3 py-2.5 text-left text-sm text-slate-700 dark:text-slate-200',
                                    index === activeIndex &&
                                        'bg-indigo-50 text-indigo-700 dark:bg-indigo-950 dark:text-indigo-200',
                                )}
                            >
                                {option.label}
                                {option.value === value && (
                                    <Check
                                        className="size-4 shrink-0"
                                        aria-hidden="true"
                                    />
                                )}
                            </button>
                        ))
                    ) : (
                        <p className="px-3 py-3 text-sm text-slate-500">
                            Không tìm thấy kết quả phù hợp.
                        </p>
                    )}
                </div>
            )}
        </div>
    );
}
