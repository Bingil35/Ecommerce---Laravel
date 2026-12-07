import { Head, useForm, usePage } from '@inertiajs/react';
import {
    AlertCircle,
    CheckCircle2,
    Eye,
    EyeOff,
    KeyRound,
    LoaderCircle,
    LockKeyhole,
    ShieldCheck,
} from 'lucide-react';
import type { FormEvent } from 'react';
import { useState } from 'react';
import SecurityController from '@/actions/App/Http/Controllers/Settings/SecurityController';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import {
    focusFirstError,
    httpErrorMessage,
    isSessionExpired,
    NETWORK_ERROR_MESSAGE,
    passwordHint,
} from '@/lib/auth-form';
import { edit } from '@/routes/security';

const fields = [
    {
        name: 'current_password',
        label: 'Mật khẩu hiện tại',
        autoComplete: 'current-password',
    },
    { name: 'password', label: 'Mật khẩu mới', autoComplete: 'new-password' },
    {
        name: 'password_confirmation',
        label: 'Xác nhận mật khẩu mới',
        autoComplete: 'new-password',
    },
] as const;
const fieldOrder = fields.map(({ name }) => name);

export default function Security({ passwordRules }: { passwordRules: string }) {
    const { auth } = usePage().props;
    const form = useForm({
        current_password: '',
        password: '',
        password_confirmation: '',
    });
    const [showPasswords, setShowPasswords] = useState(false);
    const [generalError, setGeneralError] = useState<string | null>(null);
    const [saved, setSaved] = useState(false);
    const hint = passwordHint(passwordRules);
    const minimumLength =
        Number(/minlength:\s*(\d+)/.exec(passwordRules)?.[1]) || undefined;

    const reset = () => {
        form.reset();
        form.clearErrors();
        setGeneralError(null);
        setSaved(false);
        setShowPasswords(false);
    };

    const submit = (event: FormEvent<HTMLFormElement>) => {
        event.preventDefault();
        if (form.processing) {
            return;
        }

        setGeneralError(null);
        setSaved(false);
        if (form.data.password !== form.data.password_confirmation) {
            const errors = {
                password_confirmation: 'Mật khẩu xác nhận không khớp.',
            };
            form.setError(errors);
            focusFirstError(errors, fieldOrder);
            return;
        }

        form.put(SecurityController.update.url(), {
            preserveScroll: true,
            onSuccess: () => setSaved(true),
            onError: (errors) => focusFirstError(errors, fieldOrder),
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
            onFinish: () => {
                form.reset();
                setShowPasswords(false);
            },
        });
    };

    return (
        <>
            <Head title="Bảo mật tài khoản" />
            <h1 className="sr-only">Bảo mật tài khoản</h1>

            <div className="min-w-0 space-y-5">
                {saved && (
                    <div
                        role="status"
                        className="flex gap-3 rounded-2xl border border-emerald-200 bg-emerald-50 p-4 text-sm leading-6 text-emerald-800 dark:border-emerald-900 dark:bg-emerald-950/40 dark:text-emerald-200"
                    >
                        <CheckCircle2
                            className="mt-0.5 size-5 shrink-0"
                            aria-hidden="true"
                        />
                        <p>
                            Đã đổi mật khẩu thành công. Bạn vẫn đăng nhập trên
                            thiết bị này; các phiên đăng nhập khác đã được thu
                            hồi.
                        </p>
                    </div>
                )}

                <section
                    aria-labelledby="password-title"
                    className="min-w-0 overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm dark:border-slate-800 dark:bg-slate-900"
                >
                    <header className="flex items-start gap-3 border-b border-slate-100 bg-indigo-50/60 p-5 sm:p-6 dark:border-slate-800 dark:bg-indigo-950/30">
                        <span className="flex size-11 shrink-0 items-center justify-center rounded-xl bg-indigo-100 text-indigo-700 dark:bg-indigo-950 dark:text-indigo-300">
                            <LockKeyhole
                                className="size-5"
                                aria-hidden="true"
                            />
                        </span>
                        <div className="min-w-0 space-y-1">
                            <h2
                                id="password-title"
                                className="font-semibold text-slate-900 dark:text-slate-100"
                            >
                                Đổi mật khẩu
                            </h2>
                            <p className="text-sm leading-6 text-slate-500 dark:text-slate-400">
                                Nhập mật khẩu hiện tại để xác nhận danh tính của
                                bạn.
                            </p>
                            <p className="text-xs break-all text-slate-500 dark:text-slate-400">
                                Tài khoản: {auth.user.email}
                            </p>
                        </div>
                    </header>

                    <form
                        onSubmit={submit}
                        aria-busy={form.processing}
                        className="space-y-5 p-5 sm:p-6"
                    >
                        {generalError && (
                            <div
                                role="alert"
                                className="flex gap-2 rounded-xl border border-red-200 bg-red-50 p-3 text-sm leading-6 text-red-700 dark:border-red-900 dark:bg-red-950/40 dark:text-red-200"
                            >
                                <AlertCircle
                                    className="mt-1 size-4 shrink-0"
                                    aria-hidden="true"
                                />
                                <p>{generalError}</p>
                            </div>
                        )}

                        <div className="grid min-w-0 gap-5 sm:grid-cols-2">
                            {fields.map(({ name, label, autoComplete }) => (
                                <div
                                    key={name}
                                    className={
                                        name === 'current_password'
                                            ? 'min-w-0 space-y-2 sm:col-span-2'
                                            : 'min-w-0 space-y-2'
                                    }
                                >
                                    <Label
                                        htmlFor={name}
                                        className="text-slate-700 dark:text-slate-200"
                                    >
                                        {label}{' '}
                                        <span
                                            className="text-red-500"
                                            aria-hidden="true"
                                        >
                                            *
                                        </span>
                                    </Label>
                                    <Input
                                        id={name}
                                        name={name}
                                        type={
                                            showPasswords ? 'text' : 'password'
                                        }
                                        autoComplete={autoComplete}
                                        value={form.data[name]}
                                        required
                                        minLength={
                                            name === 'current_password'
                                                ? undefined
                                                : minimumLength
                                        }
                                        passwordrules={
                                            name === 'current_password'
                                                ? undefined
                                                : passwordRules
                                        }
                                        disabled={form.processing}
                                        onChange={(event) => {
                                            form.setData(
                                                name,
                                                event.target.value,
                                            );
                                            form.clearErrors(name);
                                            if (name === 'password') {
                                                form.clearErrors(
                                                    'password_confirmation',
                                                );
                                            }
                                            setSaved(false);
                                        }}
                                        aria-invalid={Boolean(
                                            form.errors[name],
                                        )}
                                        aria-describedby={
                                            [
                                                form.errors[name]
                                                    ? name + '-error'
                                                    : null,
                                                name !== 'current_password' &&
                                                hint
                                                    ? 'password-guidance'
                                                    : null,
                                            ]
                                                .filter(Boolean)
                                                .join(' ') || undefined
                                        }
                                        className="min-h-11 rounded-xl border-slate-200 bg-slate-50 text-slate-900 focus-visible:border-indigo-400 focus-visible:ring-indigo-400/20 dark:border-slate-700 dark:bg-slate-950 dark:text-slate-100"
                                    />
                                    <InputError
                                        id={name + '-error'}
                                        role="alert"
                                        message={form.errors[name]}
                                    />
                                </div>
                            ))}
                        </div>

                        {hint && (
                            <p
                                id="password-guidance"
                                className="text-xs leading-5 text-slate-500 dark:text-slate-400"
                            >
                                {hint}
                            </p>
                        )}

                        <button
                            type="button"
                            onClick={() => setShowPasswords((value) => !value)}
                            disabled={form.processing}
                            aria-pressed={showPasswords}
                            className="inline-flex items-center gap-2 rounded text-sm font-medium text-indigo-700 focus-visible:ring-2 focus-visible:ring-indigo-400 focus-visible:outline-none disabled:opacity-50 dark:text-indigo-300"
                        >
                            {showPasswords ? (
                                <EyeOff className="size-4" aria-hidden="true" />
                            ) : (
                                <Eye className="size-4" aria-hidden="true" />
                            )}
                            {showPasswords ? 'Ẩn mật khẩu' : 'Hiện mật khẩu'}
                        </button>

                        <div className="flex flex-wrap gap-3 border-t border-slate-100 pt-5 dark:border-slate-800">
                            <Button
                                type="submit"
                                disabled={form.processing}
                                data-test="update-password-button"
                                className="min-h-10 rounded-xl bg-indigo-600 text-white hover:bg-indigo-700 dark:bg-indigo-500 dark:hover:bg-indigo-600"
                            >
                                {form.processing ? (
                                    <LoaderCircle
                                        className="size-4 animate-spin"
                                        aria-hidden="true"
                                    />
                                ) : (
                                    <KeyRound
                                        className="size-4"
                                        aria-hidden="true"
                                    />
                                )}
                                {form.processing
                                    ? 'Đang cập nhật...'
                                    : 'Đổi mật khẩu'}
                            </Button>
                            <Button
                                type="button"
                                variant="outline"
                                onClick={reset}
                                disabled={form.processing}
                                className="min-h-10 rounded-xl"
                            >
                                Hủy thay đổi
                            </Button>
                        </div>
                    </form>
                </section>

                <div className="flex gap-3 rounded-xl border border-indigo-100 bg-indigo-50/60 p-4 text-sm leading-6 text-slate-600 dark:border-indigo-900 dark:bg-indigo-950/20 dark:text-slate-300">
                    <ShieldCheck
                        className="mt-1 size-5 shrink-0 text-indigo-600 dark:text-indigo-300"
                        aria-hidden="true"
                    />
                    <p>
                        Sau khi đổi mật khẩu, thiết bị hiện tại vẫn giữ đăng
                        nhập. Các thiết bị khác cần đăng nhập lại bằng mật khẩu
                        mới.
                    </p>
                </div>
            </div>
        </>
    );
}

Security.layout = {
    breadcrumbs: [{ title: 'Bảo mật tài khoản', href: edit() }],
};
