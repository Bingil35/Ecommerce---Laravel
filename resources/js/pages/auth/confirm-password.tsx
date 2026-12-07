import { Head, Link, useForm } from '@inertiajs/react';
import { ArrowLeft, ShieldCheck } from 'lucide-react';
import type { FormEvent } from 'react';
import { useState } from 'react';
import {
    AuthAlert,
    AuthHeading,
    AuthPasswordField,
    AuthSubmitButton,
    authLinkClass,
} from '@/components/auth/auth-form';
import {
    focusFirstError,
    httpErrorMessage,
    isSessionExpired,
    NETWORK_ERROR_MESSAGE,
} from '@/lib/auth-form';
import { cn } from '@/lib/utils';
import { store } from '@/routes/password/confirm';
import { edit } from '@/routes/profile';

export default function ConfirmPassword() {
    const form = useForm({ password: '' });
    const [generalError, setGeneralError] = useState<string | null>(null);

    const submit = (event: FormEvent<HTMLFormElement>) => {
        event.preventDefault();
        if (form.processing) {
            return;
        }

        setGeneralError(null);
        form.submit(store(), {
            onError: (errors) => focusFirstError(errors, ['password']),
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
            onFinish: () => form.reset('password'),
        });
    };

    return (
        <>
            <Head title="Xác nhận mật khẩu" />

            <div className="space-y-6">
                <span className="flex size-14 items-center justify-center rounded-2xl bg-kala-field text-kala-blue">
                    <ShieldCheck className="size-7" aria-hidden="true" />
                </span>
                <AuthHeading
                    title="Xác nhận mật khẩu"
                    description="Vì sự an toàn của tài khoản, vui lòng nhập mật khẩu hiện tại trước khi tiếp tục."
                />

                {generalError && (
                    <AuthAlert variant="error">{generalError}</AuthAlert>
                )}

                <form
                    onSubmit={submit}
                    aria-busy={form.processing}
                    className="space-y-5"
                >
                    <AuthPasswordField
                        id="password"
                        name="password"
                        label="Mật khẩu hiện tại"
                        placeholder="Nhập mật khẩu hiện tại"
                        autoComplete="current-password"
                        autoFocus
                        required
                        disabled={form.processing}
                        value={form.data.password}
                        onChange={(event) => {
                            form.setData('password', event.target.value);
                            form.clearErrors('password');
                        }}
                        error={form.errors.password}
                    />
                    <AuthSubmitButton
                        processing={form.processing}
                        processingLabel="Đang xác nhận..."
                        data-test="confirm-password-button"
                    >
                        Xác nhận và tiếp tục
                    </AuthSubmitButton>
                </form>

                <Link
                    href={edit()}
                    className={cn(
                        authLinkClass,
                        'inline-flex items-center gap-2 text-sm',
                    )}
                >
                    <ArrowLeft className="size-4" aria-hidden="true" /> Quay lại
                    hồ sơ
                </Link>
            </div>
        </>
    );
}

ConfirmPassword.layout = { panel: 'recovery' };
