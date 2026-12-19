import { Minus, Plus } from 'lucide-react';
import { useState } from 'react';
import { cn } from '@/lib/utils';

/**
 * Ô số lượng có nút − / +. Gõ tay thì chỉ gửi khi rời ô hoặc nhấn Enter; số ngoài [1, max] được kéo về biên.
 */
export function QuantityStepper({
    value,
    max,
    onChange,
    disabled = false,
    label = 'Số lượng',
    className,
}: {
    value: number;
    max: number;
    onChange: (value: number) => void;
    disabled?: boolean;
    label?: string;
    className?: string;
}) {
    const [draft, setDraft] = useState<string | null>(null);
    const upper = Math.max(1, max);
    const commit = (raw: string) => {
        setDraft(null);
        const parsed = Number.parseInt(raw, 10);
        const next = Number.isNaN(parsed)
            ? value
            : Math.min(upper, Math.max(1, parsed));
        if (next !== value) {
            onChange(next);
        }
    };
    const button =
        'flex size-9 items-center justify-center text-kala-navy outline-none hover:bg-kala-field focus-visible:ring-2 focus-visible:ring-kala-blue disabled:cursor-not-allowed disabled:opacity-40';

    return (
        <div
            className={cn(
                'inline-flex items-center overflow-hidden rounded-lg border border-kala-field-border bg-white',
                className,
            )}
        >
            <button
                type="button"
                aria-label="Giảm số lượng"
                disabled={disabled || value <= 1}
                onClick={() => onChange(value - 1)}
                className={button}
            >
                <Minus className="size-4" />
            </button>
            <input
                type="number"
                inputMode="numeric"
                min={1}
                max={upper}
                aria-label={label}
                disabled={disabled}
                value={draft ?? String(value)}
                onChange={(event) => setDraft(event.target.value)}
                onBlur={(event) => commit(event.target.value)}
                onKeyDown={(event) => {
                    if (event.key === 'Enter') {
                        event.preventDefault();
                        commit(event.currentTarget.value);
                    }
                }}
                className="h-9 w-12 [appearance:textfield] border-x border-kala-field-border text-center text-sm text-kala-navy outline-none focus-visible:bg-kala-field disabled:opacity-60 [&::-webkit-inner-spin-button]:appearance-none [&::-webkit-outer-spin-button]:appearance-none"
            />
            <button
                type="button"
                aria-label="Tăng số lượng"
                disabled={disabled || value >= upper}
                onClick={() => onChange(value + 1)}
                className={button}
            >
                <Plus className="size-4" />
            </button>
        </div>
    );
}
