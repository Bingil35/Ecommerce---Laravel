import { cn } from '@/lib/utils';

/**
 * PLACEHOLDER logo Kala: chữ "Kala" màu navy. Chưa có file logo gốc trong repo.
 * Khi có file (đề xuất public/images/kala-logo.svg) thay phần thân bằng
 * <img src="/images/kala-logo.svg" alt="Kala" className={...} />.
 */
export function KalaLogo({ className }: { className?: string }) {
    return (
        <span
            className={cn(
                'inline-block text-3xl leading-none font-extrabold tracking-tight text-kala-navy',
                className,
            )}
        >
            Kala
        </span>
    );
}

/**
 * PLACEHOLDER hình minh họa (túi mua sắm, giày, điện thoại, hộp quà trong ảnh thiết kế).
 * Không vẽ lại hình; khi có file (đề xuất public/images/auth-illustration.png) thay bằng <img>.
 */
export function IllustrationPlaceholder({
    label = 'Hình minh họa Kala',
    className,
}: {
    label?: string;
    className?: string;
}) {
    return (
        <div
            role="img"
            aria-label={label}
            className={cn(
                'flex aspect-[4/3] w-full max-w-xs items-center justify-center rounded-3xl border-2 border-dashed border-kala-field-border bg-white/60 text-center',
                className,
            )}
        >
            <span className="text-4xl font-extrabold text-kala-blue/70">
                Kala
            </span>
        </div>
    );
}
