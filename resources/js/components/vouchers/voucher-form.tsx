import { useForm } from '@inertiajs/react';
import type { FormEvent } from 'react';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import {
    DialogContent,
    DialogDescription,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import * as adminRoutes from '@/routes/admin/coupons';
import * as shopRoutes from '@/routes/shop-owner/coupons';
import type { Voucher } from './types';

function localDate(value: string | null) {
    if (!value) return '';
    const date = new Date(value);
    return new Date(date.getTime() - date.getTimezoneOffset() * 60_000)
        .toISOString()
        .slice(0, 19);
}

function submittedDate(value: string, original?: string | null) {
    if (!value) return null;
    if (original && value === localDate(original)) return original;
    return new Date(value).toISOString();
}

export default function VoucherForm({
    platform,
    feedback,
    coupon,
    close,
}: {
    coupon: Voucher | null;
    platform: boolean;
    feedback: React.ReactNode;
    close: () => void;
}) {
    const { store, update } = platform ? adminRoutes : shopRoutes;
    const form = useForm({
        code: coupon?.code ?? '',
        discountType: coupon?.discountType ?? 'PERCENTAGE',
        discountValue: coupon ? String(coupon.discountValue) : '',
        minimumOrder: coupon?.minimumOrder ?? '',
        maximumDiscount: coupon?.maximumDiscount ?? '',
        usageLimit:
            coupon?.usageLimit === null || !coupon
                ? ''
                : String(coupon.usageLimit),
        startAt: localDate(coupon?.startAt ?? null),
        endAt: localDate(coupon?.endAt ?? null),
        status: coupon?.status ?? 'ACTIVE',
        revision: coupon?.revision ?? 1,
    });
    const generalError = (form.errors as Record<string, string | undefined>)
        .coupon;

    function submit(event: FormEvent) {
        event.preventDefault();
        form.transform((data) => ({
            ...data,
            minimumOrder: data.minimumOrder || null,
            maximumDiscount: data.maximumDiscount || null,
            usageLimit: data.usageLimit || null,
            startAt: submittedDate(data.startAt, coupon?.startAt),
            endAt: submittedDate(data.endAt, coupon?.endAt),
        }));
        const options = {
            preserveScroll: true,
            preserveState: 'errors' as const,
            onSuccess: close,
        };
        if (coupon) form.put(update(coupon.id).url, options);
        else form.post(store().url, options);
    }

    const fields = [
        {
            name: 'discountValue',
            label:
                form.data.discountType === 'PERCENTAGE'
                    ? 'Giá trị giảm (%)'
                    : 'Giá trị giảm (đ)',
            step: '1',
        },
        { name: 'minimumOrder', label: 'Đơn tối thiểu (đ)', step: '0.01' },
        { name: 'maximumDiscount', label: 'Mức giảm tối đa (đ)', step: '0.01' },
        { name: 'usageLimit', label: 'Hạn mức sử dụng', step: '1' },
    ] as const;

    return (
        <DialogContent className="max-h-[90dvh] overflow-y-auto sm:max-w-2xl">
            <DialogHeader>
                <DialogTitle>
                    {coupon ? 'Chỉnh sửa voucher' : 'Tạo voucher mới'}
                </DialogTitle>
                <DialogDescription>
                    {platform
                        ? 'Mã do quản trị viên phát hành trên toàn sàn.'
                        : 'Ưu đãi chỉ áp dụng cho sản phẩm của cửa hàng bạn.'}{' '}
                    Thời gian hiển thị theo múi giờ trên thiết bị.
                </DialogDescription>
            </DialogHeader>
            {feedback}
            <form
                onSubmit={submit}
                noValidate
                className="grid gap-4"
                aria-busy={form.processing}
            >
                <fieldset
                    disabled={form.processing}
                    className="grid min-w-0 gap-4 sm:grid-cols-2"
                >
                    <div className="grid gap-2 sm:col-span-2">
                        <Label htmlFor="voucher-code">Mã voucher</Label>
                        <Input
                            id="voucher-code"
                            autoFocus
                            value={form.data.code}
                            maxLength={30}
                            onChange={(e) =>
                                form.setData('code', e.target.value)
                            }
                            aria-invalid={!!form.errors.code}
                            aria-describedby="error-code"
                        />
                        <InputError
                            id="error-code"
                            message={form.errors.code}
                        />
                    </div>
                    <div className="grid gap-2">
                        <Label htmlFor="voucher-type">Loại giảm giá</Label>
                        <select
                            id="voucher-type"
                            className="h-9 min-w-0 rounded-md border bg-background px-3 text-sm"
                            value={form.data.discountType}
                            onChange={(e) =>
                                form.setData(
                                    'discountType',
                                    e.target.value as Voucher['discountType'],
                                )
                            }
                        >
                            <option value="PERCENTAGE">Theo phần trăm</option>
                            <option value="FIXED_AMOUNT">Theo số tiền</option>
                        </select>
                        <InputError message={form.errors.discountType} />
                    </div>
                    {fields.map(({ name, label, step }) => (
                        <div key={name} className="grid gap-2">
                            <Label htmlFor={`voucher-${name}`}>{label}</Label>
                            <Input
                                id={`voucher-${name}`}
                                type="number"
                                step={step}
                                value={form.data[name]}
                                onChange={(e) =>
                                    form.setData(name, e.target.value)
                                }
                                aria-invalid={!!form.errors[name]}
                                aria-describedby={`error-${name}`}
                            />
                            <InputError
                                id={`error-${name}`}
                                message={form.errors[name]}
                            />
                        </div>
                    ))}
                    {(['startAt', 'endAt'] as const).map((name) => (
                        <div key={name} className="grid gap-2">
                            <Label htmlFor={`voucher-${name}`}>
                                {name === 'startAt' ? 'Bắt đầu' : 'Kết thúc'}
                            </Label>
                            <Input
                                id={`voucher-${name}`}
                                type="datetime-local"
                                step="1"
                                value={form.data[name]}
                                onChange={(e) =>
                                    form.setData(name, e.target.value)
                                }
                                aria-invalid={!!form.errors[name]}
                                aria-describedby={`error-${name}`}
                            />
                            <InputError
                                id={`error-${name}`}
                                message={form.errors[name]}
                            />
                        </div>
                    ))}
                    <div className="grid gap-2">
                        <Label htmlFor="voucher-status">Trạng thái</Label>
                        <select
                            id="voucher-status"
                            className="h-9 min-w-0 rounded-md border bg-background px-3 text-sm"
                            value={form.data.status}
                            onChange={(e) =>
                                form.setData(
                                    'status',
                                    e.target.value as Voucher['status'],
                                )
                            }
                        >
                            <option value="ACTIVE">Kích hoạt</option>
                            <option value="INACTIVE">Vô hiệu hóa</option>
                        </select>
                        <InputError message={form.errors.status} />
                    </div>
                </fieldset>
                <p className="text-sm text-muted-foreground">
                    Bỏ trống đơn tối thiểu để áp dụng từ 0đ. Bỏ trống mức giảm
                    tối đa, hạn mức hoặc thời gian nếu không giới hạn. Giá trị
                    giảm phải là số nguyên dương.
                </p>
                {Object.keys(form.errors).length > 0 && (
                    <p
                        role="alert"
                        className="rounded-md bg-destructive/10 p-3 text-sm text-destructive"
                    >
                        {generalError ??
                            form.errors.revision ??
                            'Vui lòng kiểm tra thông tin được đánh dấu.'}
                    </p>
                )}
                <div className="flex flex-wrap justify-end gap-2">
                    <Button
                        type="button"
                        variant="outline"
                        disabled={form.processing}
                        onClick={close}
                    >
                        Hủy
                    </Button>
                    <Button type="submit" disabled={form.processing}>
                        {form.processing ? 'Đang lưu…' : 'Lưu voucher'}
                    </Button>
                </div>
            </form>
        </DialogContent>
    );
}
