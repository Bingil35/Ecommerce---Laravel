import { Head, router, useHttp, usePage } from '@inertiajs/react';
import { CircleCheck, CircleX, Clock, LoaderCircle, Store } from 'lucide-react';
import { useState } from 'react';
import type { FormEvent } from 'react';
import { toast } from 'sonner';
import { FormAlert } from '@/components/shop/form-alert';
import { ShopFormFields } from '@/components/shop/shop-form-fields';
import { ShopStatusBadge } from '@/components/shop/shop-status-badge';
import { Button } from '@/components/ui/button';
import { apiErrorHandlers } from '@/lib/api-form';
import { focusFirstError } from '@/lib/auth-form';
import { SHOP_FIELD_ORDER, shopFormData } from '@/lib/shop';
import { shopRegistration } from '@/routes';
import { shopRegistration as submitRegistration } from '@/routes/api/customer';
import type { ApiResponse, Shop, ShopFormData, ShopStatus } from '@/types';

export default function ShopRegister({ shop }: { shop: Shop | null }) {
    return (
        <>
            <Head title="Đăng ký bán hàng" />

            <div className="mx-auto w-full max-w-3xl px-4 py-6 sm:px-6 sm:py-8">
                <header className="mb-6">
                    <h1 className="text-2xl font-semibold tracking-tight text-slate-900 dark:text-slate-100">
                        Đăng ký bán hàng
                    </h1>
                    <p className="mt-2 text-sm leading-6 text-slate-500 dark:text-slate-400">
                        Mỗi tài khoản được mở một cửa hàng. Cửa hàng cần được
                        quản trị viên duyệt trước khi hoạt động.
                    </p>
                </header>

                {shop ? <RegistrationResult shop={shop} /> : <RegisterForm />}
            </div>
        </>
    );
}

function RegisterForm() {
    const { auth } = usePage().props;
    const form = useHttp<ShopFormData, ApiResponse<{ shop: Shop }>>(
        shopFormData(null),
    );
    const [generalError, setGeneralError] = useState<string | null>(null);

    const submit = (event: FormEvent<HTMLFormElement>) => {
        event.preventDefault();

        if (form.processing) {
            return;
        }

        setGeneralError(null);
        form.submit(submitRegistration(), {
            onSuccess: ({ message, data }) => {
                router.flushAll();
                router.replaceProp('shop', data.shop);
                toast.success(message);
            },
            onError: (errors) => {
                // `shop`: tài khoản đã có cửa hàng (ví dụ vừa đăng ký ở tab khác).
                setGeneralError(errors.shop ?? null);
                focusFirstError(errors, SHOP_FIELD_ORDER);
            },
            ...apiErrorHandlers(setGeneralError),
        }).catch(() => undefined); // Lỗi đã được hiển thị trong các callback ở trên.
    };

    return (
        <form
            onSubmit={submit}
            noValidate
            aria-busy={form.processing}
            className="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm sm:p-7 dark:border-slate-800 dark:bg-slate-900"
        >
            <FormAlert message={generalError} />
            <ShopFormFields
                data={form.data}
                errors={form.errors}
                disabled={form.processing}
                ownerEmail={auth.user.email}
                onChange={(changes) => {
                    form.setData((data) => ({ ...data, ...changes }));
                    form.clearErrors(
                        ...(Object.keys(changes) as (keyof ShopFormData)[]),
                    );
                }}
            />
            <div className="mt-7 border-t border-slate-100 pt-5 dark:border-slate-800">
                <Button
                    type="submit"
                    disabled={form.processing}
                    className="min-h-11 rounded-xl bg-indigo-600 px-5 text-white hover:bg-indigo-700 dark:bg-indigo-500 dark:hover:bg-indigo-600"
                >
                    {form.processing ? (
                        <LoaderCircle
                            className="animate-spin"
                            aria-hidden="true"
                        />
                    ) : (
                        <Store aria-hidden="true" />
                    )}
                    {form.processing ? 'Đang gửi...' : 'Gửi đăng ký'}
                </Button>
            </div>
        </form>
    );
}

const results: Record<
    ShopStatus,
    { icon: typeof Clock; title: string; description: string }
> = {
    PENDING: {
        icon: Clock,
        title: 'Đăng ký đang chờ duyệt',
        description:
            'Quản trị viên sẽ xem xét thông tin của bạn. Sau khi được duyệt, bạn có thể cập nhật hồ sơ, logo và ảnh bìa của cửa hàng.',
    },
    ACTIVE: {
        icon: CircleCheck,
        title: 'Cửa hàng đã được duyệt',
        description:
            'Tài khoản của bạn chưa được cấp quyền chủ shop. Vui lòng liên hệ quản trị viên để được hỗ trợ.',
    },
    REJECTED: {
        icon: CircleX,
        title: 'Đăng ký chưa được chấp nhận',
        description:
            'Vui lòng liên hệ quản trị viên để biết lý do và cách xử lý.',
    },
    PAUSED: {
        icon: Clock,
        title: 'Cửa hàng đang tạm nghỉ',
        description: 'Cửa hàng hiện không bán hàng.',
    },
    SUSPENDED: {
        icon: CircleX,
        title: 'Cửa hàng bị đình chỉ',
        description: 'Vui lòng liên hệ quản trị viên để được hỗ trợ.',
    },
    CLOSED: {
        icon: Store,
        title: 'Cửa hàng đã đóng',
        description:
            'Vui lòng liên hệ quản trị viên nếu bạn muốn mở lại cửa hàng.',
    },
};

function RegistrationResult({ shop }: { shop: Shop }) {
    const { icon: Icon, title, description } = results[shop.status];
    const details = [
        ['Tên cửa hàng', shop.shopName],
        ['Số điện thoại', shop.phone],
        ['Email', shop.email],
        ['Địa chỉ', shop.address],
        [
            'Ngày gửi',
            shop.createdAt &&
                new Date(shop.createdAt).toLocaleDateString('vi-VN'),
        ],
    ] as const;

    return (
        <section
            aria-labelledby="result-title"
            className="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm sm:p-7 dark:border-slate-800 dark:bg-slate-900"
        >
            <div role="status" className="flex gap-4">
                <span className="grid size-12 shrink-0 place-items-center rounded-2xl bg-indigo-50 text-indigo-600 dark:bg-indigo-950 dark:text-indigo-200">
                    <Icon className="size-6" aria-hidden="true" />
                </span>
                <div className="min-w-0 space-y-2">
                    <h2
                        id="result-title"
                        className="text-lg font-semibold text-slate-900 dark:text-slate-100"
                    >
                        {title}
                    </h2>
                    <ShopStatusBadge status={shop.status} />
                    <p className="text-sm leading-6 text-slate-500 dark:text-slate-400">
                        {description}
                    </p>
                </div>
            </div>

            <dl className="mt-6 grid gap-5 border-t border-slate-100 pt-6 sm:grid-cols-2 dark:border-slate-800">
                {details.map(([label, value]) => (
                    <div key={label} className="min-w-0">
                        <dt className="text-xs font-medium text-slate-500 dark:text-slate-400">
                            {label}
                        </dt>
                        <dd className="mt-1 text-sm break-words text-slate-800 dark:text-slate-200">
                            {value || 'Chưa cung cấp'}
                        </dd>
                    </div>
                ))}
            </dl>
        </section>
    );
}

ShopRegister.layout = {
    breadcrumbs: [{ title: 'Đăng ký bán hàng', href: shopRegistration() }],
};
