import { useEffect, useState } from 'react';
import type { ComponentProps } from 'react';
import InputError from '@/components/input-error';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { getProvinces, getWardNames } from '@/lib/vietnam-address';
import type { Province } from '@/lib/vietnam-address';
import type { ShopFormData } from '@/types';

type FieldName = Exclude<keyof ShopFormData, 'address'>;

type Props = {
    data: ShopFormData;
    errors: Partial<Record<keyof ShopFormData, string>>;
    disabled: boolean;
    /** Email dùng khi để trống ô email cửa hàng. */
    ownerEmail: string;
    onChange: (changes: Partial<ShopFormData>) => void;
};

export function ShopFormFields({
    data,
    errors,
    disabled,
    ownerEmail,
    onChange,
}: Props) {
    const { provinces, wardNames } = useAddressSuggestions(
        data.addressProvince,
    );

    const field = (name: FieldName) => ({
        id: name,
        name,
        value: data[name],
        error: errors[name],
        disabled,
        onValueChange: (value: string) => onChange({ [name]: value }),
    });

    return (
        <div className="space-y-8">
            <fieldset className="grid min-w-0 gap-5 sm:grid-cols-2">
                <legend className="mb-4 font-semibold text-slate-900 dark:text-slate-100">
                    Thông tin cơ bản
                </legend>
                <TextField
                    {...field('shopName')}
                    label="Tên cửa hàng"
                    required
                    maxLength={255}
                    autoComplete="organization"
                    className="sm:col-span-2"
                />
                <TextField
                    {...field('phone')}
                    label="Số điện thoại"
                    type="tel"
                    inputMode="numeric"
                    autoComplete="tel-national"
                    placeholder="0912345678"
                />
                <TextField
                    {...field('email')}
                    label="Email cửa hàng"
                    type="email"
                    maxLength={255}
                    autoComplete="email"
                    placeholder={ownerEmail}
                    hint="Để trống sẽ dùng email tài khoản của bạn."
                />
            </fieldset>

            <fieldset className="grid min-w-0 gap-5 sm:grid-cols-2">
                <legend className="mb-4 font-semibold text-slate-900 dark:text-slate-100">
                    Địa chỉ cửa hàng
                </legend>
                {data.address && (
                    <p className="text-sm leading-6 text-slate-500 sm:col-span-2 dark:text-slate-400">
                        Địa chỉ hiện tại: {data.address}. Nhập các ô dưới đây để
                        thay bằng địa chỉ mới.
                    </p>
                )}
                <TextField
                    {...field('addressProvince')}
                    label="Tỉnh / thành phố"
                    maxLength={120}
                    autoComplete="off"
                    placeholder="Gõ để tìm, ví dụ Hà Nội"
                    suggestions={provinces.map(({ name }) => name)}
                    onValueChange={(addressProvince) =>
                        // Xã/phường thuộc tỉnh cũ không còn đúng khi đổi tỉnh.
                        onChange({ addressProvince, addressWard: '' })
                    }
                />
                <TextField
                    {...field('addressWard')}
                    label="Xã / phường / đặc khu"
                    maxLength={160}
                    autoComplete="off"
                    placeholder="Gõ để tìm"
                    suggestions={wardNames}
                />
                <TextField
                    {...field('addressDetail')}
                    label="Địa chỉ chi tiết"
                    maxLength={1000}
                    autoComplete="street-address"
                    placeholder="Số nhà, tên đường"
                    className="sm:col-span-2"
                />
            </fieldset>
        </div>
    );
}

type TextFieldProps = Omit<ComponentProps<typeof Input>, 'onChange'> & {
    id: string;
    label: string;
    error?: string;
    hint?: string;
    suggestions?: string[];
    onValueChange: (value: string) => void;
};

function TextField({
    id,
    label,
    error,
    hint,
    suggestions,
    className,
    onValueChange,
    ...props
}: TextFieldProps) {
    return (
        <div className={className}>
            <Label htmlFor={id} className="text-slate-700 dark:text-slate-200">
                {label}
                {props.required && (
                    <span className="text-red-500" aria-hidden="true">
                        *
                    </span>
                )}
            </Label>
            <Input
                {...props}
                id={id}
                list={suggestions ? `${id}-suggestions` : undefined}
                onChange={(event) => onValueChange(event.target.value)}
                aria-invalid={Boolean(error)}
                aria-describedby={`${id}-hint ${id}-error`}
                className="mt-2 min-h-11 rounded-xl border-slate-200 bg-slate-50 text-slate-900 focus-visible:border-indigo-400 focus-visible:ring-indigo-400/20 dark:border-slate-700 dark:bg-slate-950 dark:text-slate-100"
            />
            {suggestions && (
                <datalist id={`${id}-suggestions`}>
                    {suggestions.map((suggestion) => (
                        <option key={suggestion} value={suggestion} />
                    ))}
                </datalist>
            )}
            {hint && (
                <p
                    id={`${id}-hint`}
                    className="mt-2 text-xs leading-5 text-slate-500 dark:text-slate-400"
                >
                    {hint}
                </p>
            )}
            <InputError
                id={`${id}-error`}
                role="alert"
                className="mt-2"
                message={error}
            />
        </div>
    );
}

/** Gợi ý tỉnh và xã. Không tải được thì danh sách rỗng, người dùng vẫn tự gõ. */
function useAddressSuggestions(provinceName: string) {
    const [provinces, setProvinces] = useState<Province[]>([]);
    const [wards, setWards] = useState<{ code: string; names: string[] }>();
    const provinceCode = provinces.find(
        ({ name }) => name.toLowerCase() === provinceName.trim().toLowerCase(),
    )?.code;

    useEffect(() => {
        let active = true;

        getProvinces()
            .then((items) => active && setProvinces(items))
            .catch(() => undefined);

        return () => {
            active = false;
        };
    }, []);

    useEffect(() => {
        if (!provinceCode) {
            return;
        }

        let active = true;

        getWardNames(provinceCode)
            .then((names) => active && setWards({ code: provinceCode, names }))
            .catch(() => undefined);

        return () => {
            active = false;
        };
    }, [provinceCode]);

    return {
        provinces,
        wardNames: wards && wards.code === provinceCode ? wards.names : [],
    };
}
