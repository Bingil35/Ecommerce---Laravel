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
                'inline-block text-3xl leading-none font-bold tracking-tight text-kala-navy',
                className,
            )}
        >
            Kala
        </span>
    );
}
