import { Head, Link, useForm } from '@inertiajs/react';
import { ArrowRight, Mail } from 'lucide-react';
import type { FormEvent } from 'react';
import { useEffect, useState } from 'react';
import {
    AuthAlert,
    AuthCheckbox,
    AuthField,
    AuthHeading,
    AuthPasswordField,
    authLinkClass,
    AuthSubmitButton,
    SocialLogin,
} from '@/components/auth/auth-form';
import { formatWait, useRetryCountdown } from '@/hooks/use-retry-countdown';
import {
    clearSessionExpired,
    focusFirstError,
    hasRecentSessionExpiry,
    httpErrorMessage,
    isSessionExpired,
    NETWORK_ERROR_MESSAGE,
} from '@/lib/auth-form';
import { cn } from '@/lib/utils';
import { register } from '@/routes';
import { store } from '@/routes/login';
import { request } from '@/routes/password';

type Props = {
    status?: string;
    canResetPassword: boolean;
};

const FIELD_ORDER = ['email', 'password'] as const;

export default function Login({ status, canResetPassword }: Props) {
    const form = useForm({ email: '', password: '', remember: false });
    const [generalError, setGeneralError] = useState<string | null>(null);
    const [sessionExpired] = useState(hasRecentSessionExpiry);
    const countdown = useRetryCountdown(() => form.clearErrors('email'));

    useEffect(() => {
        clearSessionExpired();
    }, []);

    // Thông báo 429 (chứa số giây lúc bị khóa) được thay bằng bộ đếm ngược ở đầu form.
    const emailError = countdown.active ? undefined : form.errors.email;

    const submit = (event: FormEvent<HTMLFormElement>) => {
        event.preventDefault();

        if (form.processing || countdown.active) {
            return;
        }

        setGeneralError(null);
        form.submit(store(), {
            onFinish: () => form.reset('password'),
            onError: (errors) => focusFirstError(errors, FIELD_ORDER),
            onHttpException: (response) => {
                if (isSessionExpired(response.status)) {
                    return;
                }

                setGeneralError(httpErrorMessage(response));

                return false;
            },
            onNetworkError: () => {
                setGeneralError(NETWORK_ERROR_MESSAGE);

                return false;
            },
        });
    };

    return (
        <>
            <Head title="Đăng nhập" />

            <AuthHeading
                title="Đăng nhập"
                description="Vui lòng đăng nhập để tiếp tục"
            />

            <div className="mt-6 space-y-3 empty:hidden">
                {sessionExpired && (
                    <AuthAlert variant="info" title="Phiên làm việc đã hết hạn">
                        Vui lòng đăng nhập lại để tiếp tục.
                    </AuthAlert>
                )}
                {status && <AuthAlert variant="success">{status}</AuthAlert>}
                {countdown.active && (
                    <AuthAlert variant="warning" title="Tạm khóa đăng nhập">
                        Bạn đã thử quá nhiều lần. Vui lòng thử lại sau{' '}
                        <strong>{formatWait(countdown.seconds)}</strong>.
                    </AuthAlert>
                )}
                {generalError && (
                    <AuthAlert variant="error">{generalError}</AuthAlert>
                )}
            </div>

            <form onSubmit={submit} className="mt-8 space-y-4">
                <AuthField
                    id="email"
                    name="email"
                    type="email"
                    label="Email"
                    hideLabel
                    icon={Mail}
                    placeholder="Email"
                    autoComplete="email"
                    inputMode="email"
                    autoFocus
                    required
                    value={form.data.email}
                    onChange={(event) =>
                        form.setData('email', event.target.value)
                    }
                    error={emailError}
                />

                <AuthPasswordField
                    id="password"
                    name="password"
                    label="Mật khẩu"
                    hideLabel
                    placeholder="Mật khẩu"
                    autoComplete="current-password"
                    required
                    value={form.data.password}
                    onChange={(event) =>
                        form.setData('password', event.target.value)
                    }
                    error={form.errors.password}
                />

                <div className="flex items-center justify-between gap-4 pt-1">
                    <AuthCheckbox
                        id="remember"
                        name="remember"
                        label="Nhớ tài khoản"
                        checked={form.data.remember}
                        onChange={(event) =>
                            form.setData('remember', event.target.checked)
                        }
                    />
                    {canResetPassword && (
                        <Link
                            href={request()}
                            className={cn(authLinkClass, 'text-sm font-medium')}
                        >
                            Quên mật khẩu?
                        </Link>
                    )}
                </div>

                <AuthSubmitButton
                    processing={form.processing}
                    processingLabel="Đang đăng nhập..."
                    disabled={countdown.active}
                    icon={ArrowRight}
                    className="mt-4"
                    data-test="login-button"
                >
                    Đăng nhập
                </AuthSubmitButton>
            </form>

            <div className="mt-8 empty:hidden">
                <SocialLogin label="Hoặc đăng nhập với" />
            </div>

            <p className="mt-8 text-center text-sm text-kala-muted">
                Chưa có tài khoản?{' '}
                <Link href={register()} className={authLinkClass}>
                    Đăng ký
                </Link>
            </p>
        </>
    );
}

Login.layout = { panel: 'welcome' };
