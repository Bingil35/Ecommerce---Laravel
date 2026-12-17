import { useHttp } from '@inertiajs/react';
import { ImagePlus, LoaderCircle, Store } from 'lucide-react';
import { useEffect, useRef, useState } from 'react';
import type { ChangeEvent } from 'react';
import { toast } from 'sonner';
import { FormAlert } from '@/components/shop/form-alert';
import { ShopStatusBadge } from '@/components/shop/shop-status-badge';
import { Button } from '@/components/ui/button';
import { apiErrorHandlers } from '@/lib/api-form';
import { updateShopProp } from '@/lib/shop';
import { cn } from '@/lib/utils';
import { images } from '@/routes/api/shop-owner/shop';
import type { ApiResponse, Shop } from '@/types';

type Kind = 'logo' | 'banner';

type ImageFormData = { file: File | null; kind: Kind };

// Khớp UploadShopImageRequest; backend vẫn kiểm tra lại theo nội dung file.
const MAX_IMAGE_SIZE = 5 * 1024 * 1024;
const IMAGE_TYPES = ['image/jpeg', 'image/png', 'image/gif', 'image/webp'];

/** Ảnh bìa và logo. Ảnh được lưu ngay khi chọn, không chờ nút lưu của form hồ sơ. */
export function ShopImages({ shop }: { shop: Shop }) {
    const form = useHttp<ImageFormData, ApiResponse<Shop>>({
        file: null,
        kind: 'logo',
    });
    const [preview, setPreview] = useState<{ kind: Kind; url: string }>();
    const [error, setError] = useState<string | null>(null);

    useEffect(
        () => () => {
            if (preview) {
                URL.revokeObjectURL(preview.url);
            }
        },
        [preview],
    );

    const upload = (kind: Kind, file: File) => {
        setError(null);

        if (!IMAGE_TYPES.includes(file.type)) {
            setError('Chỉ chấp nhận file ảnh JPG, PNG, GIF hoặc WEBP.');
            return;
        }

        if (file.size === 0 || file.size > MAX_IMAGE_SIZE) {
            setError('Ảnh phải có nội dung và dung lượng không quá 5 MB.');
            return;
        }

        setPreview({ kind, url: URL.createObjectURL(file) });
        form.transform(() => ({ file, kind }));
        form.submit(images(), {
            onSuccess: ({ message, data }) => {
                const field = kind === 'logo' ? 'logoUrl' : 'bannerUrl';
                updateShopProp(data.id, { [field]: data[field] });
                toast.success(message);
            },
            onError: (errors) =>
                setError(
                    errors.file ?? errors.kind ?? 'Không thể tải ảnh lên.',
                ),
            onFinish: () => setPreview(undefined),
            ...apiErrorHandlers(setError),
        }).catch(() => undefined); // Lỗi đã được hiển thị trong các callback ở trên.
    };

    const source = (kind: Kind) =>
        preview?.kind === kind
            ? preview.url
            : kind === 'logo'
              ? shop.logoUrl
              : shop.bannerUrl;
    const bannerUrl = source('banner');
    const logoUrl = source('logo');

    return (
        <section
            aria-label="Ảnh cửa hàng"
            aria-busy={form.processing}
            className="overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm dark:border-slate-800 dark:bg-slate-900"
        >
            <div className="relative h-40 bg-gradient-to-r from-indigo-600 to-indigo-300 sm:h-52 dark:from-indigo-950 dark:to-indigo-700">
                {bannerUrl && (
                    <img
                        src={bannerUrl}
                        alt={`Ảnh bìa của ${shop.shopName}`}
                        className="size-full object-cover"
                    />
                )}
                <ImageButton
                    label={bannerUrl ? 'Thay ảnh bìa' : 'Thêm ảnh bìa'}
                    disabled={form.processing}
                    uploading={form.processing && preview?.kind === 'banner'}
                    onChoose={(file) => upload('banner', file)}
                    className="absolute top-4 right-4"
                />
            </div>

            <div className="flex flex-col gap-4 p-5 sm:flex-row sm:items-center sm:px-7">
                <div className="relative -mt-14 grid size-24 shrink-0 place-items-center overflow-hidden rounded-2xl border-4 border-white bg-indigo-50 text-indigo-600 shadow-sm dark:border-slate-900 dark:bg-indigo-950 dark:text-indigo-200">
                    {logoUrl ? (
                        <img
                            src={logoUrl}
                            alt={`Logo của ${shop.shopName}`}
                            className="size-full object-cover"
                        />
                    ) : (
                        <Store className="size-9" aria-hidden="true" />
                    )}
                </div>
                <div className="min-w-0 flex-1 space-y-2">
                    <p className="text-lg font-semibold break-words text-slate-900 dark:text-slate-100">
                        {shop.shopName}
                    </p>
                    <ShopStatusBadge status={shop.status} />
                </div>
                <ImageButton
                    label={logoUrl ? 'Thay logo' : 'Thêm logo'}
                    disabled={form.processing}
                    uploading={form.processing && preview?.kind === 'logo'}
                    onChoose={(file) => upload('logo', file)}
                    className="self-start sm:self-center"
                />
            </div>

            <div className="px-5 pb-5 sm:px-7">
                <FormAlert message={error} />
                <p className="text-xs leading-5 text-slate-500 dark:text-slate-400">
                    JPG, PNG, GIF hoặc WEBP, tối đa 5 MB. Ảnh được lưu ngay sau
                    khi chọn.
                </p>
            </div>
        </section>
    );
}

function ImageButton({
    label,
    disabled,
    uploading,
    onChoose,
    className,
}: {
    label: string;
    disabled: boolean;
    uploading: boolean;
    onChoose: (file: File) => void;
    className?: string;
}) {
    const input = useRef<HTMLInputElement>(null);

    const choose = (event: ChangeEvent<HTMLInputElement>) => {
        const file = event.target.files?.[0];
        // Để chọn lại cùng một file vẫn kích hoạt sự kiện change.
        event.target.value = '';

        if (file) {
            onChoose(file);
        }
    };

    return (
        <div className={className}>
            <input
                ref={input}
                type="file"
                accept={IMAGE_TYPES.join(',')}
                aria-label={label}
                tabIndex={-1}
                disabled={disabled}
                onChange={choose}
                className="sr-only"
            />
            <Button
                type="button"
                variant="outline"
                disabled={disabled}
                onClick={() => input.current?.click()}
                className={cn('rounded-xl', disabled && 'cursor-wait')}
            >
                {uploading ? (
                    <LoaderCircle className="animate-spin" aria-hidden="true" />
                ) : (
                    <ImagePlus aria-hidden="true" />
                )}
                {uploading ? 'Đang tải lên...' : label}
            </Button>
        </div>
    );
}
