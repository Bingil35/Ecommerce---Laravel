import { Head, Link, useForm } from '@inertiajs/react';
import { Mail, User } from 'lucide-react';
import type { FormEvent } from 'react';
import { useState } from 'react';
import {
    AuthAlert,
    AuthCheckbox,
    AuthField,
    AuthHeading,
    authLinkClass,
    AuthPasswordField,
    AuthSubmitButton,
    SocialLogin,
} from '@/components/auth/auth-form';
import { formatWait, useRetryCountdown } from '@/hooks/use-retry-countdown';
import {
    focusFirstError,
    httpErrorMessage,
    isSessionExpired,
    NETWORK_ERROR_MESSAGE,
    passwordHint,
} from '@/lib/auth-form';
import { login, terms } from '@/routes';
import { store } from '@/routes/register';

type Props = {
    passwordRules: string;
};

const FIELD_ORDER = [
    'name',
    'email',
    'password',
    'password_confirmation',
    'terms',
] as const;

export default function Register({ passwordRules }: Props) {
    // Chỉ gửi đúng các trường CreateNewUser chấp nhận. `terms` được kiểm tra (accepted)
    // và ghi nhận ở backend; frontend không tự chặn để lỗi chỉ có một nguồn là server.
    const form = useForm({
        name: '',
        email: '',
        password: '',
        password_confirmation: '',
        terms: false,
    });
    const [generalError, setGeneralError] = useState<string | null>(null);
    const countdown = useRetryCountdown(() => form.clearErrors('email'));
    const emailError = countdown.active ? undefined : form.errors.email;

    const submit = (event: FormEvent<HTMLFormElement>) => {
        event.preventDefault();

        if (form.processing || countdown.active) {
            return;
        }

        setGeneralError(null);

        form.submit(store(), {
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

    return (
        <>
            <Head title="Đăng ký" />

            <AuthHeading
                title="Tạo tài khoản"
                description="Đăng ký để bắt đầu sử dụng Kala"
            />

            <div className="mt-6 space-y-3 empty:hidden">
                {countdown.active && (
                    <AuthAlert variant="warning" title="Tạm khóa đăng ký">
                        Bạn đã gửi quá nhiều yêu cầu. Vui lòng thử lại sau{' '}
                        <strong>{formatWait(countdown.seconds)}</strong>.
                    </AuthAlert>
                )}
                {generalError && (
                    <AuthAlert variant="error">{generalError}</AuthAlert>
                )}
            </div>

            <form onSubmit={submit} className="mt-6 space-y-4">
                <AuthField
                    id="name"
                    name="name"
                    label="Họ và tên"
                    icon={User}
                    placeholder="Nhập họ và tên"
                    autoComplete="name"
                    autoFocus
                    required
                    maxLength={255}
                    value={form.data.name}
                    onChange={(event) =>
                        form.setData('name', event.target.value)
                    }
                    error={form.errors.name}
                />

                <AuthField
                    id="email"
                    name="email"
                    type="email"
                    label="Email"
                    icon={Mail}
                    placeholder="Nhập địa chỉ email"
                    autoComplete="email"
                    inputMode="email"
                    required
                    maxLength={255}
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
                    placeholder="Nhập mật khẩu"
                    autoComplete="new-password"
                    passwordrules={passwordRules}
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
                    label="Xác nhận mật khẩu"
                    placeholder="Nhập lại mật khẩu"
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

                <AuthCheckbox
                    id="terms"
                    label={
                        <>
                            Tôi đồng ý với{' '}
                            {/* Liên kết là nội dung tương tác trong <label>: bấm vào chỉ mở
                                tab mới, trình duyệt không bật/tắt checkbox. */}
                            <a
                                href={terms().url}
                                target="_blank"
                                rel="noopener noreferrer"
                                className="font-semibold text-kala-navy underline"
                            >
                                điều khoản sử dụng
                            </a>{' '}
                            của Kala.
                        </>
                    }
                    name="terms"
                    checked={form.data.terms}
                    onChange={(event) => {
                        form.setData('terms', event.target.checked);

                        if (event.target.checked) {
                            form.clearErrors('terms');
                        }
                    }}
                    error={form.errors.terms}
                />

                <AuthSubmitButton
                    processing={form.processing}
                    processingLabel="Đang tạo tài khoản..."
                    disabled={countdown.active}
                    className="mt-2 rounded-xl"
                    data-test="register-user-button"
                >
                    Đăng ký
                </AuthSubmitButton>
            </form>

            <div className="mt-6 empty:hidden">
                <SocialLogin label="hoặc" />
            </div>

            <p className="mt-6 text-center text-sm text-kala-muted">
                Đã có tài khoản?{' '}
                <Link href={login()} className={authLinkClass}>
                    Đăng nhập
                </Link>
            </p>
        </>
    );
}

Register.layout = { panel: 'journey' };
