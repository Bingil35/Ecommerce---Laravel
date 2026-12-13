import { LoaderCircle, RefreshCw } from 'lucide-react';
import type { FormEvent } from 'react';
import { useEffect, useRef, useState } from 'react';
import AddressLocationSelect from '@/components/address-location-select';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import {
    getAddressProvinces,
    getAddressWards,
} from '@/lib/administrative-addresses';
import { focusFirstError } from '@/lib/auth-form';
import {
    AddressApiError,
    addressErrorMessage,
    customerAddresses,
} from '@/lib/customer-addresses';
import type {
    AddressErrors,
    AddressInput,
    AddressProvince,
    AddressWard,
    CustomerAddress,
} from '@/types/address';

const fieldOrder: (keyof AddressInput)[] = [
    'recipientName',
    'recipientPhone',
    'provinceCode',
    'wardCode',
    'addressDetail',
    'isDefault',
];

export default function AddressFormDialog({
    address,
    firstAddress,
    onClose,
    onSaved,
}: {
    address: CustomerAddress | null;
    firstAddress: boolean;
    onClose: () => void;
    onSaved: () => Promise<void>;
}) {
    const [form, setForm] = useState<AddressInput>({
        recipientName: address?.recipientName ?? '',
        recipientPhone: address?.recipientPhone ?? '',
        provinceCity: address?.provinceCity ?? '',
        provinceCode: address?.provinceCode ?? '',
        ward: address?.ward ?? '',
        wardCode: address?.wardCode ?? '',
        addressDetail: address?.addressDetail ?? '',
        // Chỉ gửi true khi người dùng chủ động chọn, không gửi lại trạng thái lúc mở form.
        isDefault: false,
    });
    const [errors, setErrors] = useState<AddressErrors>({});
    const [generalError, setGeneralError] = useState('');
    const [saving, setSaving] = useState(false);
    const savingRef = useRef(false);
    const [provinces, setProvinces] = useState<AddressProvince[]>([]);
    const [wards, setWards] = useState<AddressWard[]>([]);
    const [provincesLoading, setProvincesLoading] = useState(true);
    const [wardsLoading, setWardsLoading] = useState(false);
    const [provinceError, setProvinceError] = useState('');
    const [wardError, setWardError] = useState('');
    const [catalogAttempt, setCatalogAttempt] = useState(0);
    const [openLocation, setOpenLocation] = useState<
        'province' | 'ward' | null
    >(null);
    const defaultLocked = address?.isDefault === true || firstAddress;

    useEffect(() => {
        let active = true;
        setProvincesLoading(true);
        setProvinceError('');
        void getAddressProvinces()
            .then((items) => {
                if (active) setProvinces(items);
            })
            .catch(() => {
                if (active)
                    setProvinceError(
                        'Không tải được danh sách tỉnh/thành phố.',
                    );
            })
            .finally(() => {
                if (active) setProvincesLoading(false);
            });
        return () => {
            active = false;
        };
    }, [catalogAttempt]);

    useEffect(() => {
        let active = true;
        setWards([]);
        setWardError('');
        if (!form.provinceCode) {
            setWardsLoading(false);
            return () => {
                active = false;
            };
        }
        setWardsLoading(true);
        void getAddressWards(form.provinceCode)
            .then((items) => {
                if (active) setWards(items);
            })
            .catch(() => {
                if (active)
                    setWardError(
                        'Không tải được danh sách xã/phường của tỉnh đã chọn.',
                    );
            })
            .finally(() => {
                if (active) setWardsLoading(false);
            });
        return () => {
            active = false;
        };
    }, [form.provinceCode, catalogAttempt]);

    const updateText = (
        field: Exclude<keyof AddressInput, 'isDefault'>,
        value: string,
    ) => {
        setForm((current) => ({ ...current, [field]: value }));
        setErrors((current) => ({ ...current, [field]: undefined }));
    };

    const submit = async (event: FormEvent<HTMLFormElement>) => {
        event.preventDefault();
        if (savingRef.current) return;
        savingRef.current = true;
        setSaving(true);
        setErrors({});
        setGeneralError('');
        try {
            await customerAddresses.save(form, address?.id);
        } catch (error) {
            if (error instanceof AddressApiError) {
                setErrors(error.errors);
                focusFirstError(error.errors, fieldOrder);
            }
            setGeneralError(addressErrorMessage(error));
            savingRef.current = false;
            setSaving(false);
            return;
        }
        await onSaved();
    };

    const fieldError = (field: keyof AddressInput) =>
        errors[field] ? `${field}-error` : undefined;
    const textFields = [
        {
            name: 'recipientName',
            label: 'Người nhận',
            autoComplete: 'name',
            maxLength: 255,
        },
        {
            name: 'recipientPhone',
            label: 'Số điện thoại',
            autoComplete: 'tel',
            maxLength: 20,
        },
    ] as const;

    return (
        <Dialog
            open
            onOpenChange={(open) => {
                if (!open && !savingRef.current) onClose();
            }}
        >
            <DialogContent
                className="max-h-[calc(100dvh-2rem)] overflow-y-auto rounded-2xl border-slate-200 bg-white p-5 sm:max-w-xl sm:p-6 dark:border-slate-800 dark:bg-slate-900"
                onEscapeKeyDown={(event) => {
                    if (savingRef.current) event.preventDefault();
                    if (openLocation !== null) {
                        event.preventDefault();
                        setOpenLocation(null);
                    }
                }}
                onInteractOutside={(event) => {
                    if (savingRef.current) event.preventDefault();
                }}
            >
                <DialogHeader className="text-left">
                    <DialogTitle className="pr-6">
                        {address ? 'Cập nhật địa chỉ' : 'Thêm địa chỉ mới'}
                    </DialogTitle>
                    <DialogDescription>
                        Thông tin người nhận và địa chỉ giao hàng của bạn.
                    </DialogDescription>
                </DialogHeader>
                <form
                    onSubmit={(event) => void submit(event)}
                    noValidate
                    aria-busy={saving}
                    className="space-y-4"
                >
                    <div className="grid gap-4 sm:grid-cols-2">
                        {textFields.map((field) => (
                            <div key={field.name} className="space-y-2">
                                <Label htmlFor={field.name}>
                                    {field.label}
                                </Label>
                                <Input
                                    id={field.name}
                                    name={field.name}
                                    type={
                                        field.name === 'recipientPhone'
                                            ? 'tel'
                                            : 'text'
                                    }
                                    required
                                    autoComplete={field.autoComplete}
                                    maxLength={field.maxLength}
                                    value={form[field.name]}
                                    disabled={saving}
                                    className="h-11 rounded-xl"
                                    aria-invalid={
                                        !!errors[field.name] || undefined
                                    }
                                    aria-describedby={fieldError(field.name)}
                                    onChange={(event) =>
                                        updateText(
                                            field.name,
                                            event.target.value,
                                        )
                                    }
                                />
                                <InputError
                                    id={`${field.name}-error`}
                                    message={errors[field.name]}
                                />
                            </div>
                        ))}
                    </div>
                    <div className="space-y-2">
                        <Label htmlFor="provinceCode">Tỉnh / thành phố</Label>
                        <AddressLocationSelect
                            id="provinceCode"
                            open={openLocation === 'province'}
                            onOpenChange={(open) =>
                                setOpenLocation(open ? 'province' : null)
                            }
                            value={form.provinceCode}
                            options={provinces.map((province) => ({
                                value: province.code,
                                label: province.name,
                            }))}
                            placeholder={
                                provincesLoading
                                    ? 'Đang tải tỉnh/thành phố…'
                                    : 'Chọn tỉnh/thành phố'
                            }
                            disabled={
                                saving || provincesLoading || !!provinceError
                            }
                            invalid={
                                !!errors.provinceCode || !!errors.provinceCity
                            }
                            describedBy={
                                errors.provinceCode || errors.provinceCity
                                    ? 'provinceCode-error'
                                    : undefined
                            }
                            onChange={(code) => {
                                setForm((current) => ({
                                    ...current,
                                    provinceCode: code,
                                    provinceCity:
                                        provinces.find(
                                            (item) => item.code === code,
                                        )?.name ?? '',
                                    wardCode: '',
                                    ward: '',
                                }));
                                setErrors((current) => ({
                                    ...current,
                                    provinceCode: undefined,
                                    provinceCity: undefined,
                                    wardCode: undefined,
                                    ward: undefined,
                                }));
                            }}
                        />
                        <InputError
                            id="provinceCode-error"
                            message={errors.provinceCode ?? errors.provinceCity}
                        />
                    </div>
                    <div className="space-y-2">
                        <Label htmlFor="wardCode">Xã / phường / đặc khu</Label>
                        <AddressLocationSelect
                            id="wardCode"
                            open={openLocation === 'ward'}
                            onOpenChange={(open) =>
                                setOpenLocation(open ? 'ward' : null)
                            }
                            value={form.wardCode}
                            options={wards.map((ward) => ({
                                value: ward.code,
                                label: `${ward.type} ${ward.name}`,
                            }))}
                            placeholder={
                                wardsLoading
                                    ? 'Đang tải xã/phường…'
                                    : form.provinceCode
                                      ? 'Chọn xã/phường'
                                      : 'Chọn tỉnh/thành phố trước'
                            }
                            disabled={
                                saving ||
                                !form.provinceCode ||
                                wardsLoading ||
                                !!wardError ||
                                !!provinceError
                            }
                            invalid={!!errors.wardCode || !!errors.ward}
                            describedBy={
                                errors.wardCode || errors.ward
                                    ? 'wardCode-error'
                                    : undefined
                            }
                            onChange={(code) => {
                                const ward = wards.find(
                                    (item) => item.code === code,
                                );
                                setForm((current) => ({
                                    ...current,
                                    wardCode: code,
                                    ward: ward
                                        ? `${ward.type} ${ward.name}`
                                        : '',
                                }));
                                setErrors((current) => ({
                                    ...current,
                                    wardCode: undefined,
                                    ward: undefined,
                                }));
                            }}
                        />
                        <InputError
                            id="wardCode-error"
                            message={errors.wardCode ?? errors.ward}
                        />
                    </div>
                    {(provinceError || wardError) && (
                        <div
                            role="alert"
                            className="flex flex-wrap items-center justify-between gap-2 rounded-xl bg-amber-50 p-3 text-sm text-amber-900 dark:bg-amber-950/40 dark:text-amber-200"
                        >
                            <span>{provinceError || wardError}</span>
                            <Button
                                type="button"
                                variant="outline"
                                size="sm"
                                disabled={saving}
                                onClick={() =>
                                    setCatalogAttempt((attempt) => attempt + 1)
                                }
                            >
                                <RefreshCw aria-hidden="true" />
                                Thử tải lại
                            </Button>
                        </div>
                    )}
                    <div className="space-y-2">
                        <Label htmlFor="addressDetail">Địa chỉ chi tiết</Label>
                        <Input
                            id="addressDetail"
                            name="addressDetail"
                            autoComplete="street-address"
                            required
                            maxLength={1000}
                            placeholder="Số nhà, tên đường, tòa nhà…"
                            value={form.addressDetail}
                            disabled={saving}
                            className="h-11 rounded-xl"
                            aria-invalid={!!errors.addressDetail || undefined}
                            aria-describedby={fieldError('addressDetail')}
                            onChange={(event) =>
                                updateText('addressDetail', event.target.value)
                            }
                        />
                        <InputError
                            id="addressDetail-error"
                            message={errors.addressDetail}
                        />
                    </div>
                    <div className="space-y-2 rounded-xl bg-slate-50 p-3 dark:bg-slate-800/50">
                        <div className="flex items-center gap-2">
                            <Checkbox
                                id="isDefault"
                                checked={defaultLocked || form.isDefault}
                                disabled={saving || defaultLocked}
                                onCheckedChange={(checked) =>
                                    setForm((current) => ({
                                        ...current,
                                        isDefault: checked === true,
                                    }))
                                }
                            />
                            <Label htmlFor="isDefault" className="leading-6">
                                Đặt làm địa chỉ mặc định
                            </Label>
                        </div>
                        {defaultLocked && (
                            <p className="text-xs leading-5 text-slate-500 dark:text-slate-400">
                                {firstAddress
                                    ? 'Địa chỉ đầu tiên sẽ tự động được đặt làm mặc định.'
                                    : 'Để thay đổi, hãy đặt một địa chỉ khác làm mặc định.'}
                            </p>
                        )}
                        <InputError
                            id="isDefault-error"
                            message={errors.isDefault}
                        />
                    </div>
                    {generalError && (
                        <p
                            role="alert"
                            className="rounded-xl bg-rose-50 p-3 text-sm text-rose-700 dark:bg-rose-950/30 dark:text-rose-300"
                        >
                            {Object.keys(errors).length
                                ? 'Vui lòng kiểm tra các thông tin được đánh dấu.'
                                : generalError}
                        </p>
                    )}
                    <DialogFooter className="pt-2">
                        <Button
                            type="button"
                            variant="outline"
                            disabled={saving}
                            onClick={onClose}
                            className="min-h-11 rounded-xl"
                        >
                            Hủy
                        </Button>
                        <Button
                            type="submit"
                            disabled={
                                saving ||
                                provincesLoading ||
                                wardsLoading ||
                                !!provinceError ||
                                !!wardError
                            }
                            className="min-h-11 rounded-xl bg-indigo-600 text-white hover:bg-indigo-700"
                        >
                            {saving && (
                                <LoaderCircle
                                    className="size-4 animate-spin"
                                    aria-hidden="true"
                                />
                            )}
                            {saving ? 'Đang lưu…' : 'Lưu địa chỉ'}
                        </Button>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    );
}
