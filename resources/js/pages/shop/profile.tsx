import { Head, Link, useHttp, usePage } from '@inertiajs/react';
import { LoaderCircle, Save, Store } from 'lucide-react';
import { useState } from 'react';
import type { FormEvent } from 'react';
import { toast } from 'sonner';
import { FormAlert } from '@/components/shop/form-alert';
import { ShopFormFields } from '@/components/shop/shop-form-fields';
import { ShopImages } from '@/components/shop/shop-images';
import { Button } from '@/components/ui/button';
import { apiErrorHandlers } from '@/lib/api-form';
import { focusFirstError } from '@/lib/auth-form';
import { SHOP_FIELD_ORDER, shopFormData, updateShopProp } from '@/lib/shop';
import { shopRegistration } from '@/routes';
import { update } from '@/routes/api/shop-owner/shop';
import { edit } from '@/routes/shop-owner/shop';
import type { ApiResponse, Shop, ShopFormData } from '@/types';

export default function ShopProfile({ shop }: { shop: Shop | null }) {
    return (
        <>
            <Head title="Cửa hàng của tôi" />

            <div className="mx-auto w-full max-w-5xl px-4 py-6 sm:px-6 sm:py-8">
                <header className="mb-6">
                    <h1 className="text-2xl font-semibold tracking-tight text-slate-900 dark:text-slate-100">
                        Cửa hàng của tôi
                    </h1>
                    <p className="mt-2 text-sm leading-6 text-slate-500 dark:text-slate-400">
                        Quản lý thông tin, địa chỉ, logo và ảnh bìa của cửa
                        hàng.
                    </p>
                </header>

                {shop ? (
                    <div className="space-y-5">
                        <ShopImages shop={shop} />
                        <ProfileForm shop={shop} />
                    </div>
                ) : (
                    <NoShop />
                )}
            </div>
        </>
    );
}

function ProfileForm({ shop }: { shop: Shop }) {
    const { auth } = usePage().props;
    const form = useHttp<ShopFormData, ApiResponse<Shop>>(shopFormData(shop));
    const [generalError, setGeneralError] = useState<string | null>(null);

    const save = (event: FormEvent<HTMLFormElement>) => {
        event.preventDefault();

        if (form.processing) {
            return;
        }

        setGeneralError(null);
        form.submit(update(), {
            onSuccess: ({ message, data }) => {
                // Dùng lại dữ liệu đã được backend chuẩn hóa (bỏ khoảng trắng, email mặc định).
                form.setData(shopFormData(data));
                updateShopProp(data.id, {
                    shopName: data.shopName,
                    phone: data.phone,
                    email: data.email,
                    address: data.address,
                    addressProvince: data.addressProvince,
                    addressWard: data.addressWard,
                    addressDetail: data.addressDetail,
                });
                toast.success(message);
            },
            onError: (errors) => focusFirstError(errors, SHOP_FIELD_ORDER),
            ...apiErrorHandlers(setGeneralError),
        }).catch(() => undefined); // Lỗi đã được hiển thị trong các callback ở trên.
    };

    return (
        <form
            onSubmit={save}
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
            <div className="mt-7 flex flex-wrap gap-3 border-t border-slate-100 pt-5 dark:border-slate-800">
                <Button
                    type="submit"
                    disabled={form.processing || !form.isDirty}
                    className="min-h-11 rounded-xl bg-indigo-600 px-5 text-white hover:bg-indigo-700 dark:bg-indigo-500 dark:hover:bg-indigo-600"
                >
                    {form.processing ? (
                        <LoaderCircle
                            className="animate-spin"
                            aria-hidden="true"
                        />
                    ) : (
                        <Save aria-hidden="true" />
                    )}
                    {form.processing ? 'Đang lưu...' : 'Lưu thay đổi'}
                </Button>
                {form.isDirty && !form.processing && (
                    <Button
                        type="button"
                        variant="outline"
                        onClick={() => {
                            form.resetAndClearErrors();
                            setGeneralError(null);
                        }}
                        className="min-h-11 rounded-xl"
                    >
                        Hủy thay đổi
                    </Button>
                )}
            </div>
        </form>
    );
}

function NoShop() {
    const { auth } = usePage().props;
    const canRegister =
        auth.roles.includes('CUSTOMER') || auth.roles.includes('ADMIN');

    return (
        <section className="flex flex-col items-center rounded-2xl border border-dashed border-slate-300 bg-white px-5 py-12 text-center dark:border-slate-700 dark:bg-slate-900">
            <span className="grid size-14 place-items-center rounded-2xl bg-indigo-50 text-indigo-600 dark:bg-indigo-950 dark:text-indigo-200">
                <Store className="size-7" aria-hidden="true" />
            </span>
            <h2 className="mt-4 font-semibold text-slate-900 dark:text-slate-100">
                Tài khoản chưa có cửa hàng
            </h2>
            <p className="mt-2 max-w-md text-sm leading-6 text-slate-500 dark:text-slate-400">
                Thông tin cửa hàng sẽ hiển thị ở đây sau khi bạn đăng ký.
            </p>
            {canRegister && (
                <Button
                    asChild
                    className="mt-5 min-h-11 rounded-xl bg-indigo-600 px-5 text-white hover:bg-indigo-700 dark:bg-indigo-500 dark:hover:bg-indigo-600"
                >
                    <Link href={shopRegistration()}>Đăng ký bán hàng</Link>
                </Button>
            )}
        </section>
    );
}

ShopProfile.layout = {
    breadcrumbs: [{ title: 'Cửa hàng của tôi', href: edit() }],
};
