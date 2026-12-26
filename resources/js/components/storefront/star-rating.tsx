import { Star } from 'lucide-react';
import { cn } from '@/lib/utils';

const STARS = [1, 2, 3, 4, 5];

export const RATING_LABELS = [
    'Rất tệ',
    'Tệ',
    'Bình thường',
    'Tốt',
    'Tuyệt vời',
] as const;

/** Hiển thị số sao (làm tròn đến sao gần nhất). */
export function StarRating({
    value,
    className,
    starClassName = 'size-4',
}: {
    value: number;
    className?: string;
    starClassName?: string;
}) {
    const filled = Math.round(value);

    return (
        <span
            role="img"
            aria-label={`${Number.isInteger(value) ? value : value.toFixed(1)} trên 5 sao`}
            className={cn('inline-flex items-center gap-0.5', className)}
        >
            {STARS.map((star) => (
                <Star
                    key={star}
                    aria-hidden="true"
                    className={cn(
                        starClassName,
                        star <= filled
                            ? 'fill-amber-400 text-amber-400'
                            : 'text-gray-300',
                    )}
                />
            ))}
        </span>
    );
}

/** Chọn số sao khi viết đánh giá; dùng như một nhóm radio. */
export function StarInput({
    value,
    onChange,
    disabled = false,
}: {
    value: number;
    onChange: (value: number) => void;
    disabled?: boolean;
}) {
    return (
        <div className="flex flex-wrap items-center gap-1">
            <div
                role="radiogroup"
                aria-label="Số sao"
                className="flex items-center gap-1"
            >
                {STARS.map((star) => (
                    <button
                        key={star}
                        type="button"
                        role="radio"
                        aria-checked={value === star}
                        aria-label={`${star} sao: ${RATING_LABELS[star - 1]}`}
                        disabled={disabled}
                        onClick={() => onChange(star)}
                        className="rounded p-0.5 outline-none focus-visible:ring-2 focus-visible:ring-kala-blue disabled:opacity-60"
                    >
                        <Star
                            aria-hidden="true"
                            className={cn(
                                'size-8',
                                star <= value
                                    ? 'fill-amber-400 text-amber-400'
                                    : 'text-gray-300',
                            )}
                        />
                    </button>
                ))}
            </div>
            <span className="ml-1 text-sm text-kala-muted" aria-live="polite">
                {value > 0 ? RATING_LABELS[value - 1] : 'Chọn số sao'}
            </span>
        </div>
    );
}
