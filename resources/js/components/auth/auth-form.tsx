import type { LucideIcon } from 'lucide-react';
import {
    CircleAlert,
    CircleCheck,
    Eye,
    EyeOff,
    Info,
    Loader2,
    Lock,
    TriangleAlert,
} from 'lucide-react';
import type { ComponentProps, ReactNode } from 'react';
import { useId, useState } from 'react';
import { SOCIAL_LOGIN_ENABLED, SOCIAL_PROVIDERS } from '@/lib/auth-config';
import { cn } from '@/lib/utils';

/* -------------------------------------------------------------------------- */
/* Tiêu đề form                                                                */
/* -------------------------------------------------------------------------- */

export function AuthHeading({
    title,
    description,
}: {
    title: string;
    description?: ReactNode;
}) {
    return (
        <div className="space-y-2">
            <h1 className="text-2xl font-semibold tracking-tight text-kala-navy sm:text-3xl">
                {title}
            </h1>
            {description && (
                <p className="text-sm text-kala-muted">{description}</p>
            )}
        </div>
    );
}

/* -------------------------------------------------------------------------- */
/* Ô nhập                                                                      */
/* -------------------------------------------------------------------------- */

export function FieldError({ id, message }: { id: string; message?: string }) {
    if (!message) {
        return null;
    }

    return (
        <p id={id} className="flex items-start gap-1.5 text-sm text-red-700">
            <CircleAlert
                className="mt-0.5 size-4 shrink-0"
                aria-hidden="true"
            />
            <span>{message}</span>
        </p>
    );
}

const inputClass =
    'h-12 w-full rounded-xl border border-kala-field-border bg-kala-field pr-4 pl-11 text-sm text-kala-navy shadow-none transition-[border-color,box-shadow] outline-none placeholder:text-kala-muted/80 focus-visible:border-kala-blue focus-visible:ring-4 focus-visible:ring-kala-blue-ring/40 disabled:cursor-not-allowed disabled:opacity-60 read-only:bg-slate-100 aria-invalid:border-red-600 aria-invalid:ring-red-600/15';

type AuthFieldProps = Omit<ComponentProps<'input'>, 'id'> & {
    id: string;
    label: string;
    /** Ẩn nhãn khỏi mắt nhưng vẫn đọc được bằng trình đọc màn hình (ảnh 01 không có nhãn). */
    hideLabel?: boolean;
    icon: LucideIcon;
    error?: string;
    hint?: ReactNode;
    /** Nội dung đặt ở mép phải ô nhập (ví dụ nút hiện/ẩn mật khẩu). */
    trailing?: ReactNode;
};

export function AuthField({
    id,
    label,
    hideLabel = false,
    icon: Icon,
    error,
    hint,
    trailing,
    className,
    ...props
}: AuthFieldProps) {
    const errorId = `${id}-error`;
    const hintId = `${id}-hint`;
    const describedBy =
        [error ? errorId : null, hint ? hintId : null]
            .filter(Boolean)
            .join(' ') || undefined;

    return (
        <div className="space-y-1.5">
            <label
                htmlFor={id}
                className={cn(
                    'block text-sm font-medium text-kala-navy',
                    hideLabel && 'sr-only',
                )}
            >
                {label}
            </label>
            <div className="relative">
                <Icon
                    className="pointer-events-none absolute top-1/2 left-4 size-[18px] -translate-y-1/2 text-kala-muted"
                    aria-hidden="true"
                />
                <input
                    id={id}
                    aria-invalid={error ? true : undefined}
                    aria-describedby={describedBy}
                    className={cn(inputClass, trailing && 'pr-12', className)}
                    {...props}
                />
                {trailing}
            </div>
            {hint && !error && (
                <p id={hintId} className="text-xs text-kala-muted">
                    {hint}
                </p>
            )}
            <FieldError id={errorId} message={error} />
        </div>
    );
}

export function AuthPasswordField(
    props: Omit<AuthFieldProps, 'icon' | 'type' | 'trailing'>,
) {
    const [visible, setVisible] = useState(false);

    return (
        <AuthField
            {...props}
            icon={Lock}
            type={visible ? 'text' : 'password'}
            trailing={
                <button
                    type="button"
                    onClick={() => setVisible((value) => !value)}
                    aria-label={visible ? 'Ẩn mật khẩu' : 'Hiện mật khẩu'}
                    aria-pressed={visible}
                    aria-controls={props.id}
                    className="absolute top-1/2 right-2 flex size-9 -translate-y-1/2 items-center justify-center rounded-lg text-kala-muted transition-colors outline-none hover:text-kala-navy focus-visible:ring-2 focus-visible:ring-kala-blue"
                >
                    {visible ? (
                        <EyeOff className="size-[18px]" aria-hidden="true" />
                    ) : (
                        <Eye className="size-[18px]" aria-hidden="true" />
                    )}
                </button>
            }
        />
    );
}

/* -------------------------------------------------------------------------- */
/* Checkbox (input gốc để có sẵn bàn phím, form và trình đọc màn hình)          */
/* -------------------------------------------------------------------------- */

export function AuthCheckbox({
    id,
    label,
    error,
    ...props
}: Omit<ComponentProps<'input'>, 'type' | 'id'> & {
    id: string;
    label: ReactNode;
    error?: string;
}) {
    const errorId = `${id}-error`;

    return (
        <div className="space-y-1.5">
            <label
                htmlFor={id}
                className="inline-flex cursor-pointer items-center gap-2.5 text-sm text-kala-muted"
            >
                <input
                    id={id}
                    type="checkbox"
                    aria-invalid={error ? true : undefined}
                    aria-describedby={error ? errorId : undefined}
                    className="size-4 shrink-0 cursor-pointer rounded accent-kala-blue focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-kala-blue"
                    {...props}
                />
                <span>{label}</span>
            </label>
            <FieldError id={errorId} message={error} />
        </div>
    );
}

/* -------------------------------------------------------------------------- */
/* Nút                                                                          */
/* -------------------------------------------------------------------------- */

/** Link chữ xanh (Quên mật khẩu?, Đăng ký...). */
export const authLinkClass =
    'rounded font-semibold text-kala-blue outline-none hover:underline focus-visible:ring-2 focus-visible:ring-kala-blue';

export const primaryButtonClass =
    'inline-flex h-12 w-full items-center justify-center gap-2 rounded-full bg-kala-blue px-6 text-sm font-semibold text-white shadow-lg shadow-kala-blue/25 transition-colors outline-none hover:bg-kala-blue-hover focus-visible:ring-4 focus-visible:ring-kala-blue-ring disabled:cursor-not-allowed disabled:opacity-60 disabled:shadow-none';

export const secondaryButtonClass =
    'inline-flex h-12 w-full items-center justify-center gap-2 rounded-full border border-kala-field-border bg-white px-6 text-sm font-semibold text-kala-navy transition-colors outline-none hover:bg-kala-field focus-visible:ring-4 focus-visible:ring-kala-blue-ring disabled:cursor-not-allowed disabled:opacity-60';

export function AuthSubmitButton({
    processing,
    processingLabel = 'Đang xử lý...',
    icon: Icon,
    children,
    disabled,
    className,
    ...props
}: ComponentProps<'button'> & {
    processing: boolean;
    processingLabel?: string;
    icon?: LucideIcon;
}) {
    return (
        <button
            type="submit"
            disabled={processing || disabled}
            aria-busy={processing || undefined}
            className={cn(primaryButtonClass, className)}
            {...props}
        >
            {processing ? (
                <>
                    <Loader2
                        className="size-4 animate-spin"
                        aria-hidden="true"
                    />
                    {processingLabel}
                </>
            ) : (
                <>
                    {children}
                    {Icon && <Icon className="size-4" aria-hidden="true" />}
                </>
            )}
        </button>
    );
}

/* -------------------------------------------------------------------------- */
/* Thông báo                                                                    */
/* -------------------------------------------------------------------------- */

const alertStyles = {
    error: {
        icon: CircleAlert,
        className: 'border-red-200 bg-red-50 text-red-800',
    },
    warning: {
        icon: TriangleAlert,
        className: 'border-amber-200 bg-amber-50 text-amber-900',
    },
    success: {
        icon: CircleCheck,
        className: 'border-emerald-200 bg-emerald-50 text-emerald-800',
    },
    info: {
        icon: Info,
        className: 'border-kala-field-border bg-kala-field text-kala-navy',
    },
} as const;

export function AuthAlert({
    variant,
    title,
    children,
    icon,
    className,
}: {
    variant: keyof typeof alertStyles;
    title?: string;
    children?: ReactNode;
    icon?: LucideIcon;
    className?: string;
}) {
    const style = alertStyles[variant];
    const Icon = icon ?? style.icon;
    const urgent = variant === 'error' || variant === 'warning';

    return (
        <div
            role={urgent ? 'alert' : 'status'}
            className={cn(
                'flex gap-3 rounded-xl border px-4 py-3 text-sm',
                style.className,
                className,
            )}
        >
            <Icon className="mt-0.5 size-5 shrink-0" aria-hidden="true" />
            <div className="space-y-1">
                {title && <p className="font-semibold">{title}</p>}
                {children && <div className="leading-relaxed">{children}</div>}
            </div>
        </div>
    );
}

/* -------------------------------------------------------------------------- */
/* Đăng nhập mạng xã hội (ẩn cho tới khi SOCIAL_LOGIN_ENABLED = true)           */
/* -------------------------------------------------------------------------- */

export function SocialLogin({ label }: { label: string }) {
    const labelId = useId();

    if (!SOCIAL_LOGIN_ENABLED || SOCIAL_PROVIDERS.length === 0) {
        return null;
    }

    return (
        <div className="space-y-4" role="group" aria-labelledby={labelId}>
            <div className="flex items-center gap-3">
                <span className="h-px flex-1 bg-kala-field-border" />
                <span id={labelId} className="text-xs text-kala-muted">
                    {label}
                </span>
                <span className="h-px flex-1 bg-kala-field-border" />
            </div>
            <div className="grid grid-cols-2 gap-3">
                {SOCIAL_PROVIDERS.map((provider) => (
                    // Chuyển hướng OAuth là điều hướng toàn trang, không dùng Inertia Link.
                    <a
                        key={provider.id}
                        href={provider.href}
                        className={cn(secondaryButtonClass, 'h-11')}
                    >
                        <img src={provider.logoSrc} alt="" className="size-4" />
                        {provider.label}
                    </a>
                ))}
            </div>
        </div>
    );
}
