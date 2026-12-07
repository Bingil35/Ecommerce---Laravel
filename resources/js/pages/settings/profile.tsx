import { Head, useForm, usePage } from '@inertiajs/react';
import {
    AlertCircle,
    CheckCircle2,
    ImagePlus,
    LoaderCircle,
    Mail,
    Pencil,
    Save,
    Send,
    ShieldCheck,
    UserRound,
    X,
} from 'lucide-react';
import type { ChangeEvent, FormEvent } from 'react';
import { useEffect, useRef, useState } from 'react';
import ProfileController from '@/actions/App/Http/Controllers/Settings/ProfileController';
import DeleteUser from '@/components/delete-user';
import InputError from '@/components/input-error';
import { Avatar, AvatarFallback, AvatarImage } from '@/components/ui/avatar';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { useInitials } from '@/hooks/use-initials';
import { formatWait, useRetryCountdown } from '@/hooks/use-retry-countdown';
import {
    focusFirstError,
    httpErrorMessage,
    isSessionExpired,
    NETWORK_ERROR_MESSAGE,
} from '@/lib/auth-form';
import { cn } from '@/lib/utils';
import { edit } from '@/routes/profile';
import { send } from '@/routes/verification';
import type { User } from '@/types';

type ProfileFormData = {
    _method: 'patch';
    name: string;
    email: string;
    avatar: File | null;
};

const MAX_AVATAR_SIZE = 2 * 1024 * 1024;
const AVATAR_TYPES = ['image/jpeg', 'image/png', 'image/webp'];
const fields = [
    {
        name: 'name',
        label: 'Họ và tên',
        type: 'text',
        autoComplete: 'name',
        icon: UserRound,
    },
    {
        name: 'email',
        label: 'Email',
        type: 'email',
        autoComplete: 'email',
        icon: Mail,
    },
] as const;

function profileData(user: User): ProfileFormData {
    return {
        _method: 'patch',
        name: user.name,
        email: user.email,
        avatar: null,
    };
}

export default function Profile({
    mustVerifyEmail,
    status,
}: {
    mustVerifyEmail: boolean;
    status?: string;
}) {
    const { auth } = usePage().props;
    const user = auth.user;
    const form = useForm<ProfileFormData>(profileData(user));
    const verificationForm = useForm({});
    const countdown = useRetryCountdown(() => verificationForm.clearErrors());
    const getInitials = useInitials();
    const fileInput = useRef<HTMLInputElement>(null);
    const avatarButton = useRef<HTMLButtonElement>(null);
    const objectUrl = useRef<string | null>(null);
    const [editing, setEditing] = useState(false);
    const [preview, setPreview] = useState<string | null>(null);
    const [avatarInputError, setAvatarInputError] = useState<string | null>(
        null,
    );
    const [generalError, setGeneralError] = useState<string | null>(null);
    const [savedMessage, setSavedMessage] = useState<string | null>(null);
    const [verificationError, setVerificationError] = useState<string | null>(
        null,
    );
    const [verificationSent, setVerificationSent] = useState(
        status === 'verification-link-sent',
    );
    const verificationErrors = verificationForm.errors as Partial<
        Record<string, string>
    >;
    const avatarError = avatarInputError ?? form.errors.avatar;
    const unverified = mustVerifyEmail && user.email_verified_at === null;
    const emailChanged =
        form.data.email.trim().toLowerCase() !== user.email.toLowerCase();

    useEffect(() => {
        return () => {
            if (objectUrl.current) {
                URL.revokeObjectURL(objectUrl.current);
            }
        };
    }, []);

    const clearPreview = (clearInput = true) => {
        if (objectUrl.current) {
            URL.revokeObjectURL(objectUrl.current);
            objectUrl.current = null;
        }

        setPreview(null);

        if (clearInput && fileInput.current) {
            fileInput.current.value = '';
        }
    };

    const resetSelection = () => {
        clearPreview();
        setAvatarInputError(null);
        form.setData('avatar', null);
        form.clearErrors('avatar');
    };

    const beginEdit = () => {
        clearPreview();
        form.setData(profileData(user));
        form.clearErrors();
        setAvatarInputError(null);
        setGeneralError(null);
        setSavedMessage(null);
        setEditing(true);
    };

    const cancelEdit = () => {
        resetSelection();
        form.setData(profileData(user));
        form.clearErrors();
        setGeneralError(null);
        setEditing(false);
    };

    const chooseAvatar = (event: ChangeEvent<HTMLInputElement>) => {
        const file = event.target.files?.[0];

        if (!file || form.processing) {
            return;
        }

        clearPreview(false);
        setAvatarInputError(null);
        form.setData('avatar', null);
        form.clearErrors('avatar');
        setGeneralError(null);

        if (!AVATAR_TYPES.includes(file.type)) {
            event.target.value = '';
            setAvatarInputError('Vui lòng chọn ảnh JPG, PNG hoặc WebP.');
            return;
        }

        if (file.size === 0 || file.size > MAX_AVATAR_SIZE) {
            event.target.value = '';
            setAvatarInputError(
                'Ảnh phải có nội dung và dung lượng không quá 2 MB.',
            );
            return;
        }

        objectUrl.current = URL.createObjectURL(file);
        setPreview(objectUrl.current);
        form.setData('avatar', file);
    };

    const save = (event: FormEvent<HTMLFormElement>) => {
        event.preventDefault();

        if (form.processing || avatarInputError) {
            return;
        }

        setGeneralError(null);
        setSavedMessage(null);

        // Laravel nhận file qua multipart POST, dùng _method để giữ route PATCH hiện có.
        form.post(ProfileController.update.url(), {
            forceFormData: true,
            preserveScroll: true,
            onSuccess: (page) => {
                const updatedData = profileData(page.props.auth.user);
                form.setData(updatedData);
                form.setDefaults(updatedData);
                form.clearErrors();
                clearPreview();
                setAvatarInputError(null);
                setEditing(false);
                setVerificationSent(false);
                verificationForm.clearErrors();
                setVerificationError(null);
                setSavedMessage(
                    emailChanged
                        ? 'Đã lưu hồ sơ. Vui lòng xác minh email mới để tiếp tục sử dụng đầy đủ tài khoản.'
                        : 'Thông tin cá nhân đã được cập nhật.',
                );
            },
            onError: (errors) => {
                if (errors.avatar) {
                    avatarButton.current?.focus();
                } else {
                    focusFirstError(errors, ['name', 'email']);
                }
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

    const resendVerification = (event: FormEvent<HTMLFormElement>) => {
        event.preventDefault();

        if (verificationForm.processing || countdown.active) {
            return;
        }

        setVerificationError(null);
        setVerificationSent(false);
        verificationForm.clearErrors();
        verificationForm.submit(send(), {
            preserveScroll: true,
            onSuccess: () => setVerificationSent(true),
            onHttpException: (response) => {
                if (isSessionExpired(response.status)) {
                    return;
                }

                setVerificationError(httpErrorMessage(response));
                return false;
            },
            onNetworkError: () => {
                setVerificationError(NETWORK_ERROR_MESSAGE);
                return false;
            },
        });
    };

    return (
        <>
            <Head title="Hồ sơ cá nhân" />

            <div className="space-y-5">
                {savedMessage && (
                    <div
                        role="status"
                        className="flex gap-3 rounded-2xl border border-emerald-200 bg-emerald-50 p-4 text-sm leading-6 text-emerald-800 dark:border-emerald-900 dark:bg-emerald-950/50 dark:text-emerald-200"
                    >
                        <CheckCircle2
                            className="mt-0.5 size-5 shrink-0"
                            aria-hidden="true"
                        />
                        <p>{savedMessage}</p>
                    </div>
                )}

                {unverified && (
                    <section
                        aria-labelledby="verification-title"
                        className="rounded-2xl border border-amber-200 bg-amber-50 p-5 dark:border-amber-900 dark:bg-amber-950/40"
                    >
                        <div className="flex gap-3">
                            <Mail
                                className="mt-0.5 size-5 shrink-0 text-amber-700 dark:text-amber-300"
                                aria-hidden="true"
                            />
                            <div className="min-w-0 space-y-2">
                                <h2
                                    id="verification-title"
                                    className="font-semibold text-amber-900 dark:text-amber-100"
                                >
                                    Email chưa được xác minh
                                </h2>
                                <p className="text-sm leading-6 text-amber-800 dark:text-amber-200">
                                    Bạn vẫn có thể cập nhật hồ sơ. Hãy xác minh{' '}
                                    <strong className="break-all">
                                        {user.email}
                                    </strong>{' '}
                                    để truy cập dashboard và các chức năng cần
                                    xác minh email.
                                </p>
                                <form onSubmit={resendVerification}>
                                    <Button
                                        type="submit"
                                        variant="outline"
                                        disabled={
                                            verificationForm.processing ||
                                            countdown.active
                                        }
                                        className="mt-1 h-auto min-h-10 border-amber-300 bg-white whitespace-normal text-amber-900 hover:bg-amber-100 dark:border-amber-800 dark:bg-amber-950 dark:text-amber-100 dark:hover:bg-amber-900"
                                    >
                                        {verificationForm.processing ? (
                                            <LoaderCircle
                                                className="size-4 animate-spin"
                                                aria-hidden="true"
                                            />
                                        ) : (
                                            <Send
                                                className="size-4"
                                                aria-hidden="true"
                                            />
                                        )}
                                        {verificationForm.processing
                                            ? 'Đang gửi...'
                                            : 'Gửi lại liên kết xác minh'}
                                    </Button>
                                </form>
                                {verificationSent && (
                                    <p
                                        role="status"
                                        className="text-sm text-amber-900 dark:text-amber-100"
                                    >
                                        Đã yêu cầu gửi liên kết xác minh. Vui
                                        lòng kiểm tra email của bạn.
                                    </p>
                                )}
                                {countdown.active && (
                                    <p
                                        role="status"
                                        className="text-sm text-amber-900 dark:text-amber-100"
                                    >
                                        Vui lòng chờ{' '}
                                        {formatWait(countdown.seconds)} trước
                                        khi gửi lại.
                                    </p>
                                )}
                                <InputError
                                    role="alert"
                                    message={
                                        verificationError ??
                                        (countdown.active
                                            ? undefined
                                            : verificationErrors.email)
                                    }
                                />
                            </div>
                        </div>
                    </section>
                )}

                <section
                    aria-labelledby="profile-title"
                    className="overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm dark:border-slate-800 dark:bg-slate-900"
                >
                    <div className="flex flex-col gap-4 border-b border-slate-100 bg-gradient-to-r from-indigo-50 to-white p-5 sm:flex-row sm:items-center sm:p-7 dark:border-slate-800 dark:from-indigo-950/60 dark:to-slate-900">
                        <Avatar className="size-20 rounded-2xl border border-indigo-100 bg-white sm:size-24 dark:border-indigo-900 dark:bg-slate-800">
                            <AvatarImage
                                src={
                                    preview ??
                                    user.avatar_url ??
                                    user.avatar ??
                                    undefined
                                }
                                alt={'Ảnh đại diện của ' + user.name}
                                className="object-cover"
                            />
                            <AvatarFallback className="rounded-2xl bg-indigo-100 text-2xl font-semibold text-indigo-700 dark:bg-indigo-950 dark:text-indigo-200">
                                {getInitials(user.name)}
                            </AvatarFallback>
                        </Avatar>
                        <div className="min-w-0 flex-1">
                            <p className="text-lg font-semibold break-words text-slate-900 dark:text-slate-100">
                                {user.name}
                            </p>
                            <p className="mt-1 text-sm break-all text-slate-500 dark:text-slate-400">
                                {user.email}
                            </p>
                            <span
                                className={cn(
                                    'mt-3 inline-flex items-center gap-1.5 rounded-full px-2.5 py-1 text-xs font-medium',
                                    unverified
                                        ? 'bg-amber-100 text-amber-800 dark:bg-amber-950 dark:text-amber-200'
                                        : 'bg-emerald-50 text-emerald-700 dark:bg-emerald-950 dark:text-emerald-200',
                                )}
                            >
                                <ShieldCheck
                                    className="size-3.5"
                                    aria-hidden="true"
                                />
                                {unverified
                                    ? 'Chưa xác minh email'
                                    : 'Đã xác minh email'}
                            </span>
                        </div>
                        {!editing && (
                            <Button
                                type="button"
                                onClick={beginEdit}
                                className="self-start rounded-xl bg-indigo-600 text-white hover:bg-indigo-700 sm:self-center dark:bg-indigo-500 dark:hover:bg-indigo-600"
                            >
                                <Pencil className="size-4" aria-hidden="true" />
                                Chỉnh sửa
                            </Button>
                        )}
                    </div>

                    <div className="p-5 sm:p-7">
                        <h2
                            id="profile-title"
                            className="font-semibold text-slate-900 dark:text-slate-100"
                        >
                            Thông tin cá nhân
                        </h2>
                        <p className="mt-1 mb-6 text-sm leading-6 text-slate-500 dark:text-slate-400">
                            Quản lý họ tên, email và ảnh đại diện của bạn.
                        </p>

                        {generalError && (
                            <div
                                role="alert"
                                className="mb-5 flex gap-2 rounded-xl border border-red-200 bg-red-50 p-3 text-sm text-red-700 dark:border-red-900 dark:bg-red-950/50 dark:text-red-200"
                            >
                                <AlertCircle
                                    className="mt-0.5 size-4 shrink-0"
                                    aria-hidden="true"
                                />
                                <p>{generalError}</p>
                            </div>
                        )}

                        {editing ? (
                            <form
                                onSubmit={save}
                                encType="multipart/form-data"
                                className="space-y-6"
                                aria-busy={form.processing}
                            >
                                <div className="rounded-xl border border-dashed border-indigo-200 bg-indigo-50/40 p-4 dark:border-indigo-900 dark:bg-indigo-950/20">
                                    <Label
                                        htmlFor="avatar"
                                        className="text-slate-800 dark:text-slate-200"
                                    >
                                        Ảnh đại diện
                                    </Label>
                                    <p
                                        id="avatar-help"
                                        className="mt-1 text-xs leading-5 text-slate-500 dark:text-slate-400"
                                    >
                                        JPG, PNG hoặc WebP, tối đa 2 MB. Ảnh chỉ
                                        được cập nhật khi bạn bấm Lưu thay đổi.
                                    </p>
                                    <input
                                        ref={fileInput}
                                        id="avatar"
                                        name="avatar"
                                        type="file"
                                        accept="image/jpeg,image/png,image/webp"
                                        className="sr-only"
                                        tabIndex={-1}
                                        disabled={form.processing}
                                        onChange={chooseAvatar}
                                        aria-describedby="avatar-help avatar-error"
                                        aria-invalid={Boolean(avatarError)}
                                    />
                                    <div className="mt-3 flex flex-wrap gap-2">
                                        <Button
                                            ref={avatarButton}
                                            type="button"
                                            variant="outline"
                                            onClick={() =>
                                                fileInput.current?.click()
                                            }
                                            disabled={form.processing}
                                            className="rounded-lg"
                                            aria-describedby="avatar-help avatar-error"
                                        >
                                            <ImagePlus
                                                className="size-4"
                                                aria-hidden="true"
                                            />
                                            {user.avatar_url || user.avatar
                                                ? 'Thay ảnh'
                                                : 'Chọn ảnh'}
                                        </Button>
                                        {(form.data.avatar || avatarError) && (
                                            <Button
                                                type="button"
                                                variant="ghost"
                                                onClick={resetSelection}
                                                disabled={form.processing}
                                                className="rounded-lg"
                                            >
                                                <X
                                                    className="size-4"
                                                    aria-hidden="true"
                                                />
                                                Hủy lựa chọn
                                            </Button>
                                        )}
                                    </div>
                                    {form.data.avatar && (
                                        <p className="mt-3 text-xs leading-5 break-all text-indigo-700 dark:text-indigo-300">
                                            Đã chọn: {form.data.avatar.name} ·{' '}
                                            {(
                                                form.data.avatar.size / 1024
                                            ).toFixed(0)}{' '}
                                            KB — chưa lưu
                                        </p>
                                    )}
                                    <InputError
                                        id="avatar-error"
                                        role="alert"
                                        className="mt-2"
                                        message={avatarError ?? undefined}
                                    />
                                </div>

                                <div className="grid gap-5 sm:grid-cols-2">
                                    {fields.map(
                                        ({
                                            name,
                                            label,
                                            type,
                                            autoComplete,
                                        }) => (
                                            <div
                                                key={name}
                                                className="min-w-0 space-y-2"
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
                                                    type={type}
                                                    autoComplete={autoComplete}
                                                    maxLength={255}
                                                    required
                                                    value={form.data[name]}
                                                    disabled={form.processing}
                                                    onChange={(event) => {
                                                        form.setData(
                                                            name,
                                                            event.target.value,
                                                        );
                                                        form.clearErrors(name);
                                                    }}
                                                    aria-invalid={Boolean(
                                                        form.errors[name],
                                                    )}
                                                    aria-describedby={
                                                        name + '-error'
                                                    }
                                                    className="min-h-11 rounded-xl border-slate-200 bg-slate-50 text-slate-900 focus-visible:border-indigo-400 focus-visible:ring-indigo-400/20 dark:border-slate-700 dark:bg-slate-950 dark:text-slate-100"
                                                />
                                                <InputError
                                                    id={name + '-error'}
                                                    role="alert"
                                                    message={form.errors[name]}
                                                />
                                            </div>
                                        ),
                                    )}
                                </div>

                                {emailChanged && (
                                    <p
                                        role="status"
                                        className="flex gap-2 rounded-xl bg-amber-50 p-3 text-sm leading-6 text-amber-800 dark:bg-amber-950/50 dark:text-amber-200"
                                    >
                                        <AlertCircle
                                            className="mt-1 size-4 shrink-0"
                                            aria-hidden="true"
                                        />
                                        <span>
                                            Sau khi đổi email, bạn đăng nhập
                                            bằng email mới với mật khẩu hiện tại
                                            và cần xác minh lại địa chỉ mới.
                                        </span>
                                    </p>
                                )}

                                {form.progress && (
                                    <div className="space-y-2">
                                        <label
                                            htmlFor="avatar-upload-progress"
                                            className="text-xs text-slate-500 dark:text-slate-400"
                                        >
                                            Đang tải lên:{' '}
                                            {form.progress.percentage ?? 0}%
                                        </label>
                                        <progress
                                            id="avatar-upload-progress"
                                            value={
                                                form.progress.percentage ?? 0
                                            }
                                            max={100}
                                            className="h-2 w-full accent-indigo-600"
                                        />
                                    </div>
                                )}

                                <div className="flex flex-wrap gap-3 border-t border-slate-100 pt-5 dark:border-slate-800">
                                    <Button
                                        type="submit"
                                        disabled={
                                            form.processing ||
                                            Boolean(avatarInputError)
                                        }
                                        data-test="update-profile-button"
                                        className="min-h-10 rounded-xl bg-indigo-600 text-white hover:bg-indigo-700 dark:bg-indigo-500 dark:hover:bg-indigo-600"
                                    >
                                        {form.processing ? (
                                            <LoaderCircle
                                                className="size-4 animate-spin"
                                                aria-hidden="true"
                                            />
                                        ) : (
                                            <Save
                                                className="size-4"
                                                aria-hidden="true"
                                            />
                                        )}
                                        {form.processing
                                            ? 'Đang lưu...'
                                            : 'Lưu thay đổi'}
                                    </Button>
                                    <Button
                                        type="button"
                                        variant="outline"
                                        disabled={form.processing}
                                        onClick={cancelEdit}
                                        className="min-h-10 rounded-xl"
                                    >
                                        <X
                                            className="size-4"
                                            aria-hidden="true"
                                        />
                                        Hủy
                                    </Button>
                                </div>
                            </form>
                        ) : (
                            <dl className="grid gap-5 sm:grid-cols-2">
                                {fields.map(({ name, label, icon: Icon }) => (
                                    <div key={name} className="min-w-0">
                                        <dt className="mb-2 text-xs font-medium text-slate-500 dark:text-slate-400">
                                            {label}
                                        </dt>
                                        <dd className="flex min-h-11 items-start gap-2 rounded-xl border border-slate-200 bg-slate-50 px-3.5 py-3 text-sm text-slate-800 dark:border-slate-700 dark:bg-slate-950 dark:text-slate-200">
                                            <Icon
                                                className="mt-0.5 size-4 shrink-0 text-slate-400"
                                                aria-hidden="true"
                                            />
                                            <span className="min-w-0 break-all">
                                                {user[name]}
                                            </span>
                                        </dd>
                                    </div>
                                ))}
                            </dl>
                        )}
                    </div>
                </section>

                <section className="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm sm:p-7 dark:border-slate-800 dark:bg-slate-900">
                    <DeleteUser />
                </section>
            </div>
        </>
    );
}

Profile.layout = {
    breadcrumbs: [{ title: 'Hồ sơ cá nhân', href: edit() }],
};
