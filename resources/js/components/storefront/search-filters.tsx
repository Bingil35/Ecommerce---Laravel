import { ChevronDown, ChevronRight, RotateCw, Star } from 'lucide-react';
import { useId, useImperativeHandle, useState } from 'react';
import type { FormEvent, ReactNode, Ref } from 'react';
import { categoryTrail } from '@/components/storefront/category-nav';
import { Skeleton } from '@/components/ui/skeleton';
import type { PublicApiError } from '@/hooks/use-public-api';
import { RATING_OPTIONS } from '@/lib/product-search';
import type { SearchState } from '@/lib/product-search';
import { formatNumber, formatPrice } from '@/lib/storefront';
import { cn } from '@/lib/utils';
import type { PublicBrand, PublicCategory, PublicShopLocation } from '@/types';

export type Remote<T> = {
    data: T | null;
    error: PublicApiError | null;
    loading: boolean;
    retry: () => void;
};

type Patch = (patch: Partial<SearchState>) => void;

/** Cho nút "Áp dụng" chung (bảng lọc trên mobile) lưu khoảng giá đang nhập. */
export type PriceRangeHandle = {
    /** Lưu khoảng giá nếu đã đổi; false khi không hợp lệ (lỗi hiện tại chỗ). */
    apply: () => boolean;
};

/** Thêm hoặc bỏ một giá trị khỏi danh sách đang chọn. */
const toggle = (values: string[], value: string, on: boolean) =>
    on ? [...values, value] : values.filter((v) => v !== value);

const focusRing =
    'outline-none focus-visible:ring-2 focus-visible:ring-kala-blue focus-visible:ring-offset-1';
const optionRow =
    'flex min-h-8 cursor-pointer items-center gap-2 rounded-md px-1 text-sm text-kala-navy hover:bg-kala-field';
const control = 'size-4 shrink-0 accent-kala-blue';
const linkButton = cn(
    'rounded-sm text-sm font-medium text-kala-blue hover:underline',
    focusRing,
);

function Section({ title, children }: { title: string; children: ReactNode }) {
    return (
        <fieldset className="space-y-2 border-t border-kala-field-border/70 pt-4 first:border-t-0 first:pt-0">
            <legend className="float-left mb-2 w-full text-sm font-semibold text-kala-navy">
                {title}
            </legend>
            <div className="clear-both space-y-1">{children}</div>
        </fieldset>
    );
}

/** Khối lấy dữ liệu riêng: đang tải, lỗi nhỏ có nút thử lại, hoặc nội dung. Lỗi không chặn kết quả. */
function RemoteBlock<T>({
    remote,
    label,
    children,
}: {
    remote: Remote<T>;
    label: string;
    children: (data: T) => ReactNode;
}) {
    if (remote.error) {
        return (
            <div role="alert" className="space-y-1.5 text-sm text-kala-muted">
                <p>Chưa tải được {label}.</p>
                <button
                    type="button"
                    onClick={remote.retry}
                    className={cn(linkButton, 'inline-flex items-center gap-1')}
                >
                    <RotateCw className="size-3.5" />
                    Thử lại
                </button>
            </div>
        );
    }
    if (remote.loading || remote.data === null) {
        return (
            <div aria-hidden className="space-y-2">
                <Skeleton className="h-4 w-3/4" />
                <Skeleton className="h-4 w-1/2" />
                <Skeleton className="h-4 w-2/3" />
            </div>
        );
    }

    return children(remote.data);
}

/** Danh sách dài: hiện `limit` mục đầu và nút "Xem thêm / Thu gọn". */
function ShowMore<T>({
    items,
    limit,
    pinned,
    render,
}: {
    items: T[];
    limit: number;
    /** Mục phải luôn hiện (đang chọn) dù nằm ngoài phần thu gọn. */
    pinned?: (item: T) => boolean;
    render: (item: T) => ReactNode;
}) {
    const [expanded, setExpanded] = useState(false);
    const visible =
        expanded || items.length <= limit
            ? items
            : items.filter((item, i) => i < limit || pinned?.(item));

    return (
        <>
            <ul className="space-y-0.5">{visible.map(render)}</ul>
            {items.length > limit && (
                <button
                    type="button"
                    aria-expanded={expanded}
                    onClick={() => setExpanded(!expanded)}
                    className={cn(linkButton, 'mt-1 px-1')}
                >
                    {expanded
                        ? 'Thu gọn'
                        : `Xem thêm (${items.length - limit})`}
                </button>
            )}
        </>
    );
}

function CategoryTree({
    categories,
    selected,
    onChange,
}: {
    categories: PublicCategory[];
    selected: string[];
    onChange: Patch;
}) {
    const isSelected = (node: PublicCategory) =>
        selected.includes(node.slug) || selected.includes(node.id);
    // Nhánh chứa các mục đang chọn mở sẵn (gồm cả tổ tiên của chúng).
    const trail = selected.flatMap((value) =>
        categoryTrail(categories, value).map((node) => node.id),
    );
    // Nhánh chứa mục đang chọn mở sẵn; người dùng có thể đóng/mở từng nhánh.
    const [toggled, setToggled] = useState<Record<string, boolean>>({});
    const isOpen = (node: PublicCategory) =>
        toggled[node.id] ?? trail.includes(node.id);

    const renderNode = (node: PublicCategory) => {
        const open = isOpen(node);

        return (
            <li key={node.id}>
                <div className="flex items-center gap-0.5">
                    <label className={cn(optionRow, 'min-w-0 flex-1')}>
                        <input
                            type="checkbox"
                            className={control}
                            checked={isSelected(node)}
                            onChange={(e) =>
                                onChange({
                                    categories: toggle(
                                        selected.filter(
                                            (v) =>
                                                v !== node.slug &&
                                                v !== node.id,
                                        ),
                                        node.slug,
                                        e.target.checked,
                                    ),
                                })
                            }
                        />
                        <span
                            className={cn(
                                'truncate',
                                isSelected(node) &&
                                    'font-semibold text-kala-blue',
                            )}
                        >
                            {node.name}
                        </span>
                    </label>
                    {node.children.length > 0 && (
                        <button
                            type="button"
                            aria-expanded={open}
                            aria-label={`${open ? 'Thu gọn' : 'Mở'} danh mục ${node.name}`}
                            onClick={() =>
                                setToggled({ ...toggled, [node.id]: !open })
                            }
                            className={cn(
                                'flex size-7 shrink-0 items-center justify-center rounded-md text-kala-muted hover:bg-kala-field',
                                focusRing,
                            )}
                        >
                            {open ? (
                                <ChevronDown className="size-4" />
                            ) : (
                                <ChevronRight className="size-4" />
                            )}
                        </button>
                    )}
                </div>
                {open && node.children.length > 0 && (
                    <ul className="ml-3 space-y-0.5 border-l border-kala-field-border/70 pl-2">
                        {node.children.map(renderNode)}
                    </ul>
                )}
            </li>
        );
    };

    if (categories.length === 0) {
        return <p className="text-sm text-kala-muted">Chưa có danh mục.</p>;
    }

    return (
        <ShowMore
            items={categories}
            limit={8}
            pinned={(node) => trail.includes(node.id)}
            render={renderNode}
        />
    );
}

/** Lọc ba trạng thái: Tất cả (không lọc), có, không — khớp inStock/featured của API. */
function TriState({
    name,
    value,
    labels,
    onChange,
}: {
    name: string;
    value: boolean | null;
    labels: [string, string];
    onChange: (value: boolean | null) => void;
}) {
    const options: [boolean | null, string][] = [
        [null, 'Tất cả'],
        [true, labels[0]],
        [false, labels[1]],
    ];

    return options.map(([option, label]) => (
        <label key={String(option)} className={optionRow}>
            <input
                type="radio"
                name={name}
                className={control}
                checked={value === option}
                onChange={() => onChange(option)}
            />
            {label}
        </label>
    ));
}

function PriceRange({
    min,
    max,
    serverError,
    onChange,
    ref,
    showApply,
}: {
    min: number | null;
    max: number | null;
    serverError?: string;
    onChange: Patch;
    ref?: Ref<PriceRangeHandle>;
    /** Ẩn khi đã có nút "Áp dụng" chung (bảng lọc trên mobile); Enter vẫn áp dụng. */
    showApply: boolean;
}) {
    const id = useId();
    const [from, setFrom] = useState(min === null ? '' : String(min));
    const [to, setTo] = useState(max === null ? '' : String(max));
    const [error, setError] = useState<string | null>(null);
    const message = error ?? serverError ?? null;
    // Chỉ nhận chữ số: chặn chữ, dấu trừ, dấu thập phân.
    const digits = (value: string) => value.replace(/\D/g, '').slice(0, 16);

    const apply = () => {
        const priceMin = from === '' ? null : Number(from);
        const priceMax = to === '' ? null : Number(to);
        if (priceMin !== null && priceMax !== null && priceMin > priceMax) {
            setError('Giá "Từ" phải nhỏ hơn hoặc bằng giá "Đến".');

            return false;
        }
        setError(null);
        // Không đổi thì không điều hướng (giữ trang hiện tại).
        if (priceMin !== min || priceMax !== max) {
            onChange({ priceMin, priceMax });
        }

        return true;
    };
    useImperativeHandle(ref, () => ({ apply }));

    const submit = (event: FormEvent) => {
        event.preventDefault();
        apply();
    };

    const input = cn(
        'h-9 w-full min-w-0 rounded-lg border border-kala-field-border bg-white px-3 text-sm text-kala-navy placeholder:text-kala-muted/80 focus-visible:border-kala-blue',
        'outline-none focus-visible:ring-2 focus-visible:ring-kala-blue-ring/60',
        message && 'border-red-500',
    );

    return (
        <form onSubmit={submit} noValidate className="space-y-2">
            <div className="flex items-center gap-2">
                <label className="min-w-0 flex-1">
                    <span className="sr-only">Giá từ (đồng)</span>
                    <input
                        inputMode="numeric"
                        placeholder="Từ"
                        value={from}
                        onChange={(e) => setFrom(digits(e.target.value))}
                        aria-invalid={message ? true : undefined}
                        aria-describedby={message ? `${id}-error` : undefined}
                        className={input}
                    />
                </label>
                <span aria-hidden className="text-kala-muted">
                    –
                </span>
                <label className="min-w-0 flex-1">
                    <span className="sr-only">Giá đến (đồng)</span>
                    <input
                        inputMode="numeric"
                        placeholder="Đến"
                        value={to}
                        onChange={(e) => setTo(digits(e.target.value))}
                        aria-invalid={message ? true : undefined}
                        aria-describedby={message ? `${id}-error` : undefined}
                        className={input}
                    />
                </label>
            </div>
            {message && (
                <p
                    id={`${id}-error`}
                    role="alert"
                    className="text-xs text-red-600"
                >
                    {message}
                </p>
            )}
            {showApply && (
                <button
                    type="submit"
                    className={cn(
                        'h-9 w-full rounded-full border border-kala-blue text-sm font-medium text-kala-blue hover:bg-kala-panel',
                        focusRing,
                    )}
                >
                    Áp dụng
                </button>
            )}
        </form>
    );
}

export function SearchFilters({
    state,
    onChange,
    categories,
    brands,
    locations,
    priceError,
    priceRef,
}: {
    state: SearchState;
    onChange: Patch;
    categories: Remote<PublicCategory[]>;
    brands: Remote<PublicBrand[]>;
    locations: Remote<PublicShopLocation[]>;
    /** Lỗi 422 của priceMin/priceMax từ API (khi URL bị sửa tay). */
    priceError?: string;
    /** Có khi dùng trong bảng lọc có nút "Áp dụng" chung: nút đó lưu cả khoảng giá. */
    priceRef?: Ref<PriceRangeHandle>;
}) {
    const radio = useId();
    const isBrandSelected = (brand: PublicBrand) =>
        state.brands.includes(brand.slug) || state.brands.includes(brand.id);
    const toggleBrand = (brand: PublicBrand) =>
        onChange({
            brands: isBrandSelected(brand)
                ? state.brands.filter((b) => b !== brand.slug && b !== brand.id)
                : [...state.brands, brand.slug],
        });

    return (
        <div className="space-y-4">
            <Section title="Danh mục">
                <RemoteBlock remote={categories} label="danh mục">
                    {(data) => (
                        <CategoryTree
                            categories={data}
                            selected={state.categories}
                            onChange={onChange}
                        />
                    )}
                </RemoteBlock>
            </Section>

            <Section title="Thương hiệu">
                <RemoteBlock remote={brands} label="thương hiệu">
                    {(data) =>
                        data.length === 0 ? (
                            <p className="text-sm text-kala-muted">
                                Chưa có thương hiệu.
                            </p>
                        ) : (
                            <ShowMore
                                items={data}
                                limit={6}
                                pinned={isBrandSelected}
                                render={(brand) => (
                                    <li key={brand.id}>
                                        <label className={optionRow}>
                                            <input
                                                type="checkbox"
                                                className={control}
                                                checked={isBrandSelected(brand)}
                                                onChange={() =>
                                                    toggleBrand(brand)
                                                }
                                            />
                                            <span className="truncate">
                                                {brand.name}
                                            </span>
                                        </label>
                                    </li>
                                )}
                            />
                        )
                    }
                </RemoteBlock>
            </Section>

            <Section title="Địa chỉ cửa hàng">
                <RemoteBlock
                    remote={locations}
                    label="danh sách địa chỉ cửa hàng"
                >
                    {(data) =>
                        data.length === 0 ? (
                            <p className="text-sm text-kala-muted">
                                Chưa có cửa hàng nào ghi địa chỉ.
                            </p>
                        ) : (
                            <>
                                <ShowMore
                                    items={data}
                                    limit={6}
                                    pinned={(l) =>
                                        state.shopProvinces.includes(l.province)
                                    }
                                    render={(location) => (
                                        <li key={location.province}>
                                            <label className={optionRow}>
                                                <input
                                                    type="checkbox"
                                                    className={control}
                                                    checked={state.shopProvinces.includes(
                                                        location.province,
                                                    )}
                                                    onChange={(e) =>
                                                        onChange({
                                                            shopProvinces:
                                                                toggle(
                                                                    state.shopProvinces,
                                                                    location.province,
                                                                    e.target
                                                                        .checked,
                                                                ),
                                                        })
                                                    }
                                                />
                                                <span className="min-w-0 flex-1 truncate">
                                                    {location.province}
                                                </span>
                                                <span className="text-xs text-kala-muted">
                                                    {formatNumber(
                                                        location.productCount,
                                                    )}
                                                    <span className="sr-only">
                                                        {' '}
                                                        sản phẩm
                                                    </span>
                                                </span>
                                            </label>
                                        </li>
                                    )}
                                />
                            </>
                        )
                    }
                </RemoteBlock>
            </Section>

            <Section title="Khoảng giá (₫)">
                <PriceRange
                    key={`${state.priceMin}-${state.priceMax}`}
                    min={state.priceMin}
                    max={state.priceMax}
                    serverError={priceError}
                    onChange={onChange}
                    ref={priceRef}
                    showApply={priceRef === undefined}
                />
            </Section>

            <Section title="Đánh giá">
                <label className={optionRow}>
                    <input
                        type="radio"
                        name={`${radio}-rating`}
                        className={control}
                        checked={state.ratingMin === null}
                        onChange={() => onChange({ ratingMin: null })}
                    />
                    Tất cả
                </label>
                {RATING_OPTIONS.map((rating) => (
                    <label key={rating} className={optionRow}>
                        <input
                            type="radio"
                            name={`${radio}-rating`}
                            className={control}
                            checked={state.ratingMin === rating}
                            onChange={() => onChange({ ratingMin: rating })}
                        />
                        <Star
                            aria-hidden
                            className="size-3.5 fill-amber-400 text-amber-400"
                        />
                        Từ {rating} sao trở lên
                    </label>
                ))}
            </Section>

            <Section title="Tồn kho">
                <TriState
                    name={`${radio}-stock`}
                    value={state.inStock}
                    labels={['Còn hàng', 'Hết hàng']}
                    onChange={(inStock) => onChange({ inStock })}
                />
            </Section>

            <Section title="Nổi bật">
                <TriState
                    name={`${radio}-featured`}
                    value={state.featured}
                    labels={['Sản phẩm nổi bật', 'Không nổi bật']}
                    onChange={(featured) => onChange({ featured })}
                />
            </Section>
        </div>
    );
}

/** Nhãn ngắn của khoảng giá cho chip. */
export function priceLabel(min: number | null, max: number | null): string {
    if (min !== null && max !== null) {
        return `${formatPrice(min)} – ${formatPrice(max)}`;
    }

    return min !== null
        ? `Từ ${formatPrice(min)}`
        : `Đến ${formatPrice(max ?? 0)}`;
}
