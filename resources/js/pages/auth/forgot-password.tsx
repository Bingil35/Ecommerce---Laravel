import { Head, Link, useForm } from '@inertiajs/react';
import { ArrowLeft, Mail, MailCheck, RotateCw } from 'lucide-react';
import type { FormEvent } from 'react';
import { useState } from 'react';
import {
    AuthAlert,
    AuthField,
    AuthHeading,
    authLinkClass,
    AuthSubmitButton,
    secondaryButtonClass,
} from '@/components/auth/auth-form';
import { formatWait, useRetryCountdown } from '@/hooks/use-retry-countdown';
import {
    focusFirstError,
    httpErrorMessage,
    isSessionExpired,
    NETWORK_ERROR_MESSAGE,
} from '@/lib/auth-form';
import { cn } from '@/lib/utils';
import { login } from '@/routes';
import { email as sendResetLink } from '@/routes/password';

export default function ForgotPassword({ status }: { status?: string }) {
    const form = useForm({ email: '' });
    const [editing, setEditing] = useState(false);
    const [generalError, setGeneralError] = useState<string | null>(null);
    const countdown = useRetryCountdown(() => form.clearErrors('email'));
    const emailError = countdown.active ? undefined : form.errors.email;

    // Backend luôn trả cùng một thông báo trung tính (passwords.sent), dù email có tồn tại
    // hay không, nên giao diện cũng chỉ có một trạng thái "đã gửi".
    const sent = Boolean(status) && !editing;

    const send = (event?: FormEvent<HTMLFormElement>) => {
        event?.preventDefault();

        if (form.processing || countdown.active) {
            return;
        }

        setGeneralError(null);
        form.submit(sendResetLink(), {
            onSuccess: () => setEditing(false),
            onError: (errors) => {
                // Lỗi định dạng/giới hạn tần suất: quay lại form để hiện lỗi trên trường email.
                setEditing(true);
                focusFirstError(errors, ['email']);
            },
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

    const alerts = (
        <div className="mt-6 space-y-3 empty:hidden">
            {countdown.active && (
                <AuthAlert variant="warning" title="Vui lòng chờ">
                    Bạn đã gửi quá nhiều yêu cầu. Vui lòng thử lại sau{' '}
                    <strong>{formatWait(countdown.seconds)}</strong>.
                </AuthAlert>
            )}
            {generalError && (
                <AuthAlert variant="error">{generalError}</AuthAlert>
            )}
        </div>
    );

    return (
        <>
            <Head title="Quên mật khẩu" />

            {sent ? (
                <div className="space-y-6">
                    <span className="flex size-14 items-center justify-center rounded-2xl bg-kala-field text-kala-blue">
                        <MailCheck className="size-7" aria-hidden="true" />
                    </span>
                    <AuthHeading title="Kiểm tra hộp thư của bạn" />
                    <AuthAlert variant="success">{status}</AuthAlert>
                    <p className="text-sm text-kala-muted">
                        Không thấy email? Hãy kiểm tra thư mục spam hoặc gửi lại
                        sau ít phút. Liên kết chỉ có hiệu lực trong thời gian
                        ngắn.
                    </p>
                    {alerts}
                    <div className="space-y-3">
                        {form.data.email && (
                            <button
                                type="button"
                                onClick={() => send()}
                                disabled={form.processing || countdown.active}
                                aria-busy={form.processing || undefined}
                                className={secondaryButtonClass}
                            >
                                <RotateCw
                                    className={cn(
                                        'size-4',
                                        form.processing && 'animate-spin',
                                    )}
                                    aria-hidden="true"
                                />
                                {form.processing
                                    ? 'Đang gửi lại...'
                                    : 'Gửi lại liên kết'}
                            </button>
                        )}
                        <button
                            type="button"
                            onClick={() => setEditing(true)}
                            className={cn(authLinkClass, 'w-full text-sm')}
                        >
                            Dùng email khác
                        </button>
                    </div>
                </div>
            ) : (
                <>
                    <AuthHeading
                        title="Quên mật khẩu"
                        description="Nhập email đã đăng ký, chúng tôi sẽ gửi liên kết để bạn đặt lại mật khẩu."
                    />
                    {alerts}
                    <form onSubmit={send} className="mt-8 space-y-6">
                        <AuthField
                            id="email"
                            name="email"
                            type="email"
                            label="Email"
                            icon={Mail}
                            placeholder="Nhập địa chỉ email"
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
                        <AuthSubmitButton
                            processing={form.processing}
                            processingLabel="Đang gửi..."
                            disabled={countdown.active}
                            icon={Mail}
                            data-test="email-password-reset-link-button"
                        >
                            Gửi liên kết đặt lại
                        </AuthSubmitButton>
                    </form>
                </>
            )}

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
        </>
    );
}

ForgotPassword.layout = { panel: 'recovery' };
