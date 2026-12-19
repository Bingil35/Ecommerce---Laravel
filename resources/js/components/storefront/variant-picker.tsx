import { valueState } from '@/lib/product-variants';
import type { Selection } from '@/lib/product-variants';
import { cn } from '@/lib/utils';
import type { PublicProductDetail } from '@/types';

const STATE_HINT = {
    available: undefined,
    'sold-out': 'Hết hàng',
    unavailable: 'Không có với lựa chọn hiện tại',
} as const;

/** Nút chọn giá trị cho từng thuộc tính (màu, size...). */
export function VariantPicker({
    product,
    selection,
    onSelect,
}: {
    product: PublicProductDetail;
    selection: Selection;
    onSelect: (option: number, value: string) => void;
}) {
    return (
        <div className="space-y-4">
            {product.options.map((option, index) => (
                <fieldset key={option.name}>
                    <legend className="mb-2 text-sm text-kala-muted">
                        {option.name}:{' '}
                        <span className="font-medium text-kala-navy">
                            {selection[index] || 'Chưa chọn'}
                        </span>
                    </legend>
                    <div className="flex flex-wrap gap-2">
                        {option.values.map((value) => {
                            const state = valueState(
                                product.variants,
                                selection,
                                index,
                                value,
                            );
                            const selected = selection[index] === value;

                            return (
                                <button
                                    key={value}
                                    type="button"
                                    onClick={() => onSelect(index, value)}
                                    aria-pressed={selected}
                                    title={STATE_HINT[state]}
                                    className={cn(
                                        'min-h-9 rounded-lg border px-3 text-sm transition-colors outline-none focus-visible:ring-2 focus-visible:ring-kala-blue',
                                        selected
                                            ? 'border-kala-blue bg-kala-panel font-medium text-kala-blue'
                                            : 'border-kala-field-border bg-white text-kala-navy hover:border-kala-blue',
                                        !selected &&
                                            state !== 'available' &&
                                            'border-dashed text-kala-muted',
                                        state === 'sold-out' && 'line-through',
                                    )}
                                >
                                    {value}
                                    {state !== 'available' && (
                                        <span className="sr-only">
                                            {' '}
                                            ({STATE_HINT[state]})
                                        </span>
                                    )}
                                </button>
                            );
                        })}
                    </div>
                </fieldset>
            ))}
        </div>
    );
}
