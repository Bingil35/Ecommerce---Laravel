import { useForm } from '@inertiajs/react';
import type { FormEvent } from 'react';
import { toast } from 'sonner';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogHeader,
    DialogTitle,
    DialogDescription,
    DialogFooter,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { store, update } from '@/routes/admin/catalog';

export const sections = {
    categories: 'Danh mục',
    brands: 'Thương hiệu',
    banners: 'Banner',
    product_tags: 'Nhãn sản phẩm',
};
export type Section = keyof typeof sections;
export type Item = {
    id: string;
    name: string;
    status: 'ACTIVE' | 'INACTIVE';
    slug?: string;
    image_url?: string | null;
    parent_id?: string | null;
    sort_order: number;
};

export default function ItemEditor({
    section,
    item,
    categories,
    maxUploadKiB,
    onClose,
}: {
    section: Section;
    item: Item | null;
    categories: Item[];
    maxUploadKiB: number;
    onClose: () => void;
}) {
    const form = useForm({
        name: item?.name ?? '',
        slug: item?.slug ?? '',
        parent_id: item?.parent_id ?? '',
        sort_order: String(item?.sort_order ?? 0),
        status: item?.status ?? 'ACTIVE',
        image: null as File | null,
    });
    const limitLabel =
        maxUploadKiB % 1024 === 0
            ? `${maxUploadKiB / 1024} MiB`
            : `${new Intl.NumberFormat('vi-VN').format(maxUploadKiB)} KiB`;

    function submit(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();
        if (form.data.image && form.data.image.size > maxUploadKiB * 1024) {
            form.setError('image', `Ảnh tối đa ${limitLabel}.`);
            return;
        }

        if (item) form.transform((data) => ({ ...data, _method: 'put' }));
        form.post(item ? update.url([section, item.id]) : store.url(section), {
            preserveScroll: true,
            onSuccess: () => {
                toast.success('Đã lưu thay đổi.');
                onClose();
            },
        });
    }

    return (
        <Dialog
            open
            onOpenChange={(open) => {
                if (!open && !form.processing) onClose();
            }}
        >
            <DialogContent className="max-h-[90dvh] overflow-y-auto">
                <DialogHeader>
                    <DialogTitle>
                        {item ? 'Sửa' : 'Thêm'}{' '}
                        {sections[section].toLowerCase()}
                    </DialogTitle>
                    <DialogDescription>
                        Thứ tự nhỏ hơn sẽ hiển thị trước.
                    </DialogDescription>
                </DialogHeader>
                <form onSubmit={submit} className="grid gap-4 text-sm">
                    <label className="grid gap-2 font-medium">
                        {section === 'banners' ? 'Tiêu đề' : 'Tên'}
                        <Input
                            required
                            maxLength={255}
                            value={form.data.name}
                            onChange={(e) =>
                                form.setData('name', e.target.value)
                            }
                        />
                    </label>
                    {section !== 'banners' && (
                        <label className="grid gap-2 font-medium">
                            Đường dẫn (slug)
                            <Input
                                maxLength={255}
                                placeholder="Để trống để tạo từ tên"
                                value={form.data.slug}
                                onChange={(e) =>
                                    form.setData('slug', e.target.value)
                                }
                            />
                        </label>
                    )}
                    {section === 'categories' && (
                        <label className="grid gap-2 font-medium">
                            Danh mục cha
                            <select
                                className="h-9 w-full rounded-md border bg-background px-2"
                                value={form.data.parent_id}
                                onChange={(e) =>
                                    form.setData('parent_id', e.target.value)
                                }
                            >
                                <option value="">
                                    Không có (danh mục gốc)
                                </option>
                                {categories
                                    .filter((c) => c.id !== item?.id)
                                    .map((c) => (
                                        <option key={c.id} value={c.id}>
                                            {c.name} ({c.slug})
                                            {c.status === 'INACTIVE'
                                                ? ' · Đã ẩn'
                                                : ''}
                                        </option>
                                    ))}
                            </select>
                        </label>
                    )}
                    {section !== 'product_tags' && (
                        <label className="grid gap-2 font-medium">
                            {item?.image_url ? 'Đổi ảnh' : 'Tải ảnh lên'}
                            {item?.image_url && (
                                <img
                                    src={item.image_url}
                                    alt={item.name}
                                    className="h-16 w-full rounded border object-contain"
                                />
                            )}
                            <Input
                                type="file"
                                required={!item && section === 'banners'}
                                accept="image/jpeg,image/png,image/webp,image/gif"
                                onChange={(e) => {
                                    form.clearErrors('image');
                                    form.setData(
                                        'image',
                                        e.target.files?.[0] ?? null,
                                    );
                                }}
                            />
                            <span className="text-xs font-normal text-muted-foreground">
                                JPG, PNG, WebP hoặc GIF · Tối đa {limitLabel}
                            </span>
                        </label>
                    )}
                    <div className="grid grid-cols-2 items-end gap-4">
                        <label className="grid gap-2 font-medium">
                            Thứ tự
                            <Input
                                type="number"
                                min={0}
                                max={32767}
                                required
                                value={form.data.sort_order}
                                onChange={(e) =>
                                    form.setData('sort_order', e.target.value)
                                }
                            />
                        </label>
                        <label className="flex h-9 items-center gap-2">
                            <input
                                type="checkbox"
                                checked={form.data.status === 'ACTIVE'}
                                onChange={(e) =>
                                    form.setData(
                                        'status',
                                        e.target.checked
                                            ? 'ACTIVE'
                                            : 'INACTIVE',
                                    )
                                }
                            />{' '}
                            Hoạt động
                        </label>
                    </div>
                    {Object.values(form.errors).map((error) => (
                        <p
                            role="alert"
                            key={error}
                            className="text-destructive"
                        >
                            {error}
                        </p>
                    ))}
                    <DialogFooter>
                        <Button
                            type="button"
                            variant="outline"
                            disabled={form.processing}
                            onClick={onClose}
                        >
                            Hủy
                        </Button>
                        <Button disabled={form.processing}>Lưu</Button>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    );
}
