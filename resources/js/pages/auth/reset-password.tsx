import { Head, Link, useForm } from '@inertiajs/react';
import { ArrowLeft, KeyRound, Mail, TriangleAlert } from 'lucide-react';
import type { FormEvent } from 'react';
import { useState } from 'react';
import {
    AuthAlert,
    AuthField,
    AuthHeading,
    authLinkClass,
    AuthPasswordField,
    AuthSubmitButton,
    primaryButtonClass,
} from '@/components/auth/auth-form';
import { formatWait, useRetryCountdown } from '@/hooks/use-retry-countdown';
import {
    focusFirstError,
    httpErrorMessage,
    isSessionExpired,
    NETWORK_ERROR_MESSAGE,
    passwordHint,
} from '@/lib/auth-form';
import { cn } from '@/lib/utils';
import { login } from '@/routes';
import { request, update } from '@/routes/password';

type Props = {
    token: string;
    email?: string | null;
    passwordRules: string;
};

const FIELD_ORDER = ['password', 'password_confirmation'] as const;

export default function ResetPassword({ token, email, passwordRules }: Props) {
    const form = useForm({
        token,
        email: email ?? '',
        password: '',
        password_confirmation: '',
    });
    const [generalError, setGeneralError] = useState<string | null>(null);
    const countdown = useRetryCountdown(() => form.clearErrors('email'));

    // Email và token đến từ link trong thư và không sửa được trên form, nên lỗi ở hai trường
    // này (passwords.token / passwords.user) nghĩa là link hết hạn hoặc không hợp lệ.
    const linkError = countdown.active
        ? undefined
        : (form.errors.token ?? form.errors.email);
    const linkInvalid = !token || !email || Boolean(linkError);

    const submit = (event: FormEvent<HTMLFormElement>) => {
        event.preventDefault();

        if (form.processing || countdown.active) {
            return;
        }

        setGeneralError(null);
        form.submit(update(), {
            onFinish: () => form.reset('password', 'password_confirmation'),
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

    const backToLogin = (
        <p className="mt-8 text-center text-sm">
            <Link
                href={login()}
                className={cn(
                    authLinkClass,
                    'inline-flex items-center gap-1.5',
                )}
            >
                <ArrowLeft className="size-4" aria-hidden="true" />
                Quay lại đăng nhập
            </Link>
        </p>
    );

    if (linkInvalid) {
        return (
            <>
                <Head title="Liên kết không hợp lệ" />
                <div className="space-y-6">
                    <span className="flex size-14 items-center justify-center rounded-2xl bg-amber-50 text-amber-700">
                        <TriangleAlert className="size-7" aria-hidden="true" />
                    </span>
                    <AuthHeading title="Liên kết không hợp lệ" />
                    <AuthAlert variant="warning">
                        {linkError ??
                            'Liên kết đặt lại mật khẩu không hợp lệ hoặc đã hết hạn.'}
                    </AuthAlert>
                    <p className="text-sm text-kala-muted">
                        Vui lòng yêu cầu một liên kết mới và dùng liên kết trong
                        email gần nhất.
                    </p>
                    <Link href={request()} className={primaryButtonClass}>
                        <Mail className="size-4" aria-hidden="true" />
                        Yêu cầu liên kết mới
                    </Link>
                </div>
                {backToLogin}
            </>
        );
    }

    return (
        <>
            <Head title="Đặt lại mật khẩu" />

            <AuthHeading
                title="Đặt lại mật khẩu"
                description="Tạo mật khẩu mới cho tài khoản của bạn."
            />

            <div className="mt-6 space-y-3 empty:hidden">
                {countdown.active && (
                    <AuthAlert variant="warning" title="Vui lòng chờ">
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
                    icon={Mail}
                    // "username" giúp trình quản lý mật khẩu lưu mật khẩu mới đúng tài khoản.
                    autoComplete="username"
                    value={form.data.email}
                    readOnly
                />

                <AuthPasswordField
                    id="password"
                    name="password"
                    label="Mật khẩu mới"
                    placeholder="Nhập mật khẩu mới"
                    autoComplete="new-password"
                    passwordrules={passwordRules}
                    autoFocus
                    required
                    value={form.data.password}
                    onChange={(event) =>
                        form.setData('password', event.target.value)
                    }
                    hint={passwordHint(passwordRules)}
                    error={form.errors.password}
                />

                <AuthPasswordField
                    id="password_confirmation"
                    name="password_confirmation"
                    label="Xác nhận mật khẩu mới"
                    placeholder="Nhập lại mật khẩu mới"
                    autoComplete="new-password"
                    passwordrules={passwordRules}
                    required
                    value={form.data.password_confirmation}
                    onChange={(event) =>
                        form.setData(
                            'password_confirmation',
                            event.target.value,
                        )
                    }
                    error={form.errors.password_confirmation}
                />

                <AuthSubmitButton
                    processing={form.processing}
                    processingLabel="Đang cập nhật..."
                    disabled={countdown.active}
                    icon={KeyRound}
                    className="mt-4"
                    data-test="reset-password-button"
                >
                    Đặt lại mật khẩu
                </AuthSubmitButton>
            </form>

            {backToLogin}
        </>
    );
}

ResetPassword.layout = { panel: 'recovery' };
