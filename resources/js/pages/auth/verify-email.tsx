import { Head, Link, router, useForm, usePage } from '@inertiajs/react';
import { LogOut, MailCheck, Send } from 'lucide-react';
import type { FormEvent } from 'react';
import { useState } from 'react';
import {
    AuthAlert,
    AuthHeading,
    authLinkClass,
    AuthSubmitButton,
} from '@/components/auth/auth-form';
import { formatWait, useRetryCountdown } from '@/hooks/use-retry-countdown';
import {
    httpErrorMessage,
    isSessionExpired,
    NETWORK_ERROR_MESSAGE,
} from '@/lib/auth-form';
import { cn } from '@/lib/utils';
import { logout } from '@/routes';
import { send } from '@/routes/verification';

export default function VerifyEmail({ status }: { status?: string }) {
    const { auth } = usePage().props;
    const form = useForm({});
    const [generalError, setGeneralError] = useState<string | null>(null);
    const countdown = useRetryCountdown(() => form.clearErrors());

    // Fortify đặt status = 'verification-link-sent' sau khi gửi lại mail thành công.
    const sent = status === 'verification-link-sent';
    const errors = form.errors as Partial<Record<string, string>>;
    const resendError = countdown.active ? undefined : errors.email;

    const resend = (event: FormEvent<HTMLFormElement>) => {
        event.preventDefault();

        if (form.processing || countdown.active) {
            return;
        }

        setGeneralError(null);
        form.submit(send(), {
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
            <Head title="Xác minh email" />

            <div className="space-y-6">
                <span className="flex size-14 items-center justify-center rounded-2xl bg-kala-field text-kala-blue">
                    <MailCheck className="size-7" aria-hidden="true" />
                </span>

                <AuthHeading
                    title="Xác minh email của bạn"
                    description={
                        <>
                            Chúng tôi đã gửi liên kết xác minh tới{' '}
                            <strong className="font-semibold break-all text-kala-navy">
                                {auth.user?.email}
                            </strong>
                            . Vui lòng mở email và bấm vào liên kết để kích hoạt
                            đầy đủ tài khoản.
                        </>
                    }
                />

                <div className="space-y-3 empty:hidden">
                    {sent && !form.processing && (
                        <AuthAlert variant="success" title="Đã gửi lại email">
                            Một liên kết xác minh mới vừa được gửi tới email của
                            bạn. Liên kết cũ không còn cần thiết.
                        </AuthAlert>
                    )}
                    {countdown.active && (
                        <AuthAlert variant="warning" title="Vui lòng chờ">
                            Bạn đã yêu cầu gửi lại quá nhiều lần. Vui lòng thử
                            lại sau{' '}
                            <strong>{formatWait(countdown.seconds)}</strong>.
                        </AuthAlert>
                    )}
                    {resendError && (
                        <AuthAlert variant="error">{resendError}</AuthAlert>
                    )}
                    {generalError && (
                        <AuthAlert variant="error">{generalError}</AuthAlert>
                    )}
                </div>

                <p className="text-sm text-kala-muted">
                    Không nhận được email? Hãy kiểm tra thư mục spam, hoặc gửi
                    lại liên kết bên dưới. Liên kết xác minh có thời hạn, nếu đã
                    hết hạn hãy gửi lại để nhận liên kết mới.
                </p>

                <form onSubmit={resend}>
                    <AuthSubmitButton
                        processing={form.processing}
                        processingLabel="Đang gửi..."
                        disabled={countdown.active}
                        icon={Send}
                    >
                        Gửi lại email xác minh
                    </AuthSubmitButton>
                </form>
            </div>

            <p className="mt-8 text-center text-sm">
                {/* Fortify yêu cầu đăng xuất bằng POST; wayfinder logout() mang sẵn method post. */}
                <Link
                    href={logout()}
                    as="button"
                    onClick={() => router.flushAll()}
                    className={cn(
                        authLinkClass,
                        'inline-flex items-center gap-1.5',
                    )}
                >
                    <LogOut className="size-4" aria-hidden="true" />
                    Đăng xuất
                </Link>
            </p>
        </>
    );
}

VerifyEmail.layout = { panel: 'recovery' };
