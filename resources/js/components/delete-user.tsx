import { Link, useForm, usePage } from '@inertiajs/react';
import { AlertTriangle, LoaderCircle, Trash2 } from 'lucide-react';
import type { FormEvent } from 'react';
import { useId, useRef, useState } from 'react';
import ProfileController from '@/actions/App/Http/Controllers/Settings/ProfileController';
import InputError from '@/components/input-error';
import PasswordInput from '@/components/password-input';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
    DialogTrigger,
} from '@/components/ui/dialog';
import { Label } from '@/components/ui/label';
import {
    httpErrorMessage,
    isSessionExpired,
    NETWORK_ERROR_MESSAGE,
} from '@/lib/auth-form';
import { notice } from '@/routes/verification';

export default function DeleteUser() {
    const { auth } = usePage().props;
    const form = useForm({ password: '' });
    const passwordInput = useRef<HTMLInputElement>(null);
    const passwordId = useId();
    const [open, setOpen] = useState(false);
    const [generalError, setGeneralError] = useState<string | null>(null);
    const needsVerification = auth.user.email_verified_at === null;

    const changeOpen = (nextOpen: boolean) => {
        if (form.processing) {
            return;
        }
        setOpen(nextOpen);
        form.reset();
        form.clearErrors();
        setGeneralError(null);
    };

    const submit = (event: FormEvent<HTMLFormElement>) => {
        event.preventDefault();
        if (form.processing) {
            return;
        }

        setGeneralError(null);
        form.delete(ProfileController.destroy.url(), {
            preserveScroll: true,
            onSuccess: () => setOpen(false),
            onError: () =>
                requestAnimationFrame(() => passwordInput.current?.focus()),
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
        <section
            className="min-w-0 space-y-4"
            aria-labelledby="delete-account-title"
        >
            <div className="space-y-1">
                <h2
                    id="delete-account-title"
                    className="font-semibold text-slate-900 dark:text-slate-100"
                >
                    Xóa tài khoản
                </h2>
                <p className="text-sm leading-6 text-slate-500 dark:text-slate-400">
                    Xóa vĩnh viễn tài khoản và kết thúc các phiên đăng nhập của
                    bạn.
                </p>
            </div>

            <div className="space-y-4 rounded-xl border border-rose-200 bg-rose-50 p-4 dark:border-rose-900 dark:bg-rose-950/30">
                <div className="flex gap-3 text-rose-800 dark:text-rose-200">
                    <AlertTriangle
                        className="mt-1 size-5 shrink-0"
                        aria-hidden="true"
                    />
                    <div className="space-y-1">
                        <p className="text-sm font-semibold">
                            Thao tác không thể hoàn tác
                        </p>
                        <p className="text-sm leading-6">
                            Chỉ tiếp tục khi bạn chắc chắn muốn xóa tài khoản
                            này. Bạn cần nhập mật khẩu hiện tại để xác nhận.
                        </p>
                    </div>
                </div>

                {needsVerification && (
                    <p className="text-sm leading-6 text-rose-800 dark:text-rose-200">
                        Bạn cần xác minh email trước khi xóa tài khoản.{' '}
                        <Link
                            href={notice()}
                            className="rounded font-semibold underline underline-offset-4 focus-visible:ring-2 focus-visible:outline-none"
                        >
                            Xác minh email
                        </Link>
                    </p>
                )}

                <Dialog open={open} onOpenChange={changeOpen}>
                    <DialogTrigger asChild>
                        <Button
                            type="button"
                            variant="destructive"
                            disabled={needsVerification}
                            data-test="delete-user-button"
                            className="min-h-10 rounded-xl"
                        >
                            <Trash2 className="size-4" aria-hidden="true" /> Xóa
                            tài khoản
                        </Button>
                    </DialogTrigger>
                    <DialogContent className="max-h-[calc(100dvh-2rem)] overflow-y-auto rounded-2xl border-slate-200 bg-white p-5 sm:p-6 dark:border-slate-800 dark:bg-slate-900">
                        <DialogHeader className="text-left">
                            <DialogTitle className="pr-6 text-slate-900 dark:text-slate-100">
                                Xác nhận xóa tài khoản
                            </DialogTitle>
                            <DialogDescription className="leading-6 text-slate-500 dark:text-slate-400">
                                Bạn đang xóa tài khoản{' '}
                                <strong className="font-semibold break-all text-slate-700 dark:text-slate-200">
                                    {auth.user.email}
                                </strong>
                                . Thao tác này không thể hoàn tác và sẽ đăng
                                xuất tài khoản khỏi các phiên hiện có.
                            </DialogDescription>
                        </DialogHeader>

                        <form
                            onSubmit={submit}
                            aria-busy={form.processing}
                            className="space-y-5"
                        >
                            {generalError && (
                                <p
                                    role="alert"
                                    className="rounded-xl border border-red-200 bg-red-50 p-3 text-sm leading-6 text-red-700 dark:border-red-900 dark:bg-red-950/40 dark:text-red-200"
                                >
                                    {generalError}
                                </p>
                            )}
                            <div className="space-y-2">
                                <Label
                                    htmlFor={passwordId}
                                    className="text-slate-700 dark:text-slate-200"
                                >
                                    Mật khẩu hiện tại
                                </Label>
                                <PasswordInput
                                    id={passwordId}
                                    name="password"
                                    ref={passwordInput}
                                    value={form.data.password}
                                    onChange={(event) => {
                                        form.setData(
                                            'password',
                                            event.target.value,
                                        );
                                        form.clearErrors('password');
                                    }}
                                    required
                                    autoComplete="current-password"
                                    autoFocus
                                    disabled={form.processing}
                                    aria-invalid={Boolean(form.errors.password)}
                                    aria-describedby={
                                        form.errors.password
                                            ? passwordId + '-error'
                                            : undefined
                                    }
                                    className="min-h-11 rounded-xl border-slate-200 bg-slate-50 text-slate-900 dark:border-slate-700 dark:bg-slate-950 dark:text-slate-100"
                                />
                                <InputError
                                    id={passwordId + '-error'}
                                    role="alert"
                                    message={form.errors.password}
                                />
                            </div>

                            <DialogFooter className="gap-2 border-t border-slate-100 pt-4 dark:border-slate-800">
                                <Button
                                    type="button"
                                    variant="outline"
                                    disabled={form.processing}
                                    onClick={() => changeOpen(false)}
                                    className="min-h-10 rounded-xl"
                                >
                                    Hủy
                                </Button>
                                <Button
                                    type="submit"
                                    variant="destructive"
                                    disabled={form.processing}
                                    data-test="confirm-delete-user-button"
                                    className="min-h-10 rounded-xl"
                                >
                                    {form.processing ? (
                                        <LoaderCircle
                                            className="size-4 animate-spin"
                                            aria-hidden="true"
                                        />
                                    ) : (
                                        <Trash2
                                            className="size-4"
                                            aria-hidden="true"
                                        />
                                    )}
                                    {form.processing
                                        ? 'Đang xóa...'
                                        : 'Xóa vĩnh viễn tài khoản'}
                                </Button>
                            </DialogFooter>
                        </form>
                    </DialogContent>
                </Dialog>
            </div>
        </section>
    );
}
