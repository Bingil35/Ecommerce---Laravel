import { Head, Link, useForm } from '@inertiajs/react';
import { ArrowLeft } from 'lucide-react';
import { useRef } from 'react';
import type { FormEvent } from 'react';
import MediaEditor from '@/components/products/media-editor';
import type { Media } from '@/components/products/media-editor';
import { states } from '@/components/products/product-list';
import Variants, { emptyVariant } from '@/components/products/variants';
import type { Option, Variant } from '@/components/products/variants';
import { Button } from '@/components/ui/button';
import { useAdminFeedback } from '@/hooks/use-admin-feedback';
import { Input } from '@/components/ui/input';
import { index as reviews, decide } from '@/routes/admin/product-reviews';
import { index, store, update } from '@/routes/shop-owner/products';

type Fields = {
    name: string;
    slug: string;
    category_id: string;
    description: string;
    options: Option[];
    variants: Variant[];
    media: Media[];
};
type Product = Fields & {
    id: string;
    revision: number;
    status: keyof typeof states;
    review_note: string | null;
    shop_name?: string;
};
type Props = {
    product: Product | null;
    categories: { id: string; name: string; path: string[] }[];
    review?: boolean;
    limits?: { file: number; request: number };
};
function Review({ product }: { product: Product }) {
    useAdminFeedback();
    const sending = useRef(false);
    const form = useForm({ note: '', revision: product.revision });
    function send(status: 'ACTIVE' | 'REJECTED') {
        if (sending.current || form.processing) return;
        sending.current = true;
        form.transform((data) => ({ ...data, status }));
        form.patch(decide.url(product.id), {
            onFinish: () => {
                sending.current = false;
            },
        });
    }
    return (
        <section className="space-y-3 rounded-xl border p-4">
            <h2 className="font-semibold">
                Quyết định duyệt · {product.shop_name}
            </h2>
            <Input
                aria-label="Lý do từ chối"
                placeholder="Lý do khi từ chối"
                maxLength={1000}
                value={form.data.note}
                onChange={(e) => form.setData('note', e.target.value)}
            />
            {Object.values(form.errors).map((error, i) => (
                <p role="alert" key={i} className="text-sm text-destructive">
                    {error}
                </p>
            ))}
            <div className="flex gap-3">
                <Button
                    disabled={form.processing}
                    onClick={() => send('ACTIVE')}
                >
                    Duyệt bán
                </Button>
                <Button
                    variant="destructive"
                    disabled={form.processing || !form.data.note.trim()}
                    onClick={() => send('REJECTED')}
                >
                    Từ chối
                </Button>
            </div>
        </section>
    );
}
export default function ProductEditor({
    product,
    categories,
    review = false,
    limits,
}: Props) {
    const form = useForm<Fields>({
        name: product?.name ?? '',
        slug: product?.slug ?? '',
        category_id: product?.category_id ?? '',
        description: product?.description ?? '',
        options: product?.options ?? [],
        variants: product?.variants.length ? product.variants : [emptyVariant],
        media: product?.media ?? [],
    });
    const { data, setData } = form;
    const title = review
        ? 'Duyệt sản phẩm'
        : product
          ? 'Chi tiết sản phẩm'
          : 'Tạo sản phẩm';
    function submit(e: FormEvent<HTMLFormElement>) {
        e.preventDefault();
        if (review || form.processing) return;
        const status =
            (e.nativeEvent as SubmitEvent).submitter?.getAttribute('value') ??
            'DRAFT';
        form.transform((fields) => {
            const uploads: File[] = [];
            const media = fields.media.map((m) =>
                m.file ? { upload: uploads.push(m.file) - 1 } : { id: m.id },
            );
            const cover = fields.media.findIndex((m) => m.is_cover);
            const variants = fields.variants.map((v) => ({
                id: v.id,
                sku: v.sku.trim(),
                price: v.price,
                compare_at_price: v.compare_at_price || null,
                values: v.values,
                status: v.status,
                stock: v.id ? undefined : v.stock,
            }));
            const payload = JSON.stringify({
                ...fields,
                category_id: fields.category_id || null,
                slug: fields.slug.trim(),
                variants,
                media,
                cover: cover < 0 ? null : cover,
                revision: product?.revision,
                status,
            });
            return { ...(product ? { _method: 'put' } : {}), payload, uploads };
        });
        form.post(product ? update.url(product.id) : store.url(), {
            preserveScroll: false,
        });
    }
    return (
        <main className="mx-auto w-full max-w-6xl min-w-0 space-y-5 p-4 md:p-6">
            <Head title={title} />
            <Button variant="ghost" asChild>
                <Link href={review ? reviews() : index()}>
                    <ArrowLeft />
                    Quay lại danh sách
                </Link>
            </Button>
            <h1 className="text-2xl font-semibold">
                {title}
                {product && (
                    <span className="ml-2 text-sm text-muted-foreground">
                        {states[product.status]}
                    </span>
                )}
            </h1>
            {product?.review_note && (
                <p className="rounded-md border p-3 text-sm text-destructive">
                    Lý do từ chối: {product.review_note}
                </p>
            )}
            <form onSubmit={submit} className="space-y-5">
                <fieldset
                    disabled={review || form.processing}
                    className="min-w-0 space-y-5"
                >
                    <section className="grid gap-4 rounded-xl border p-4 text-sm sm:grid-cols-2">
                        <label className="grid gap-2 sm:col-span-2">
                            Tên sản phẩm
                            <Input
                                required
                                maxLength={255}
                                value={data.name}
                                onChange={(e) =>
                                    setData('name', e.target.value)
                                }
                            />
                        </label>
                        <label className="grid gap-2">
                            Đường dẫn
                            <Input
                                placeholder="Tự tạo từ tên nếu để trống"
                                maxLength={255}
                                value={data.slug}
                                onChange={(e) =>
                                    setData('slug', e.target.value)
                                }
                            />
                        </label>
                        <label className="grid gap-2">
                            Danh mục
                            <select
                                className="h-9 w-full rounded-md border bg-background px-2"
                                value={data.category_id}
                                onChange={(e) =>
                                    setData('category_id', e.target.value)
                                }
                            >
                                <option value="">
                                    Chọn trước khi gửi duyệt
                                </option>
                                {data.category_id &&
                                    !categories.some(
                                        (c) => c.id === data.category_id,
                                    ) && (
                                        <option value={data.category_id}>
                                            Danh mục đang bị ẩn
                                        </option>
                                    )}
                                {categories.map((c) => (
                                    <option key={c.id} value={c.id}>
                                        {'— '.repeat(c.path.length - 1) +
                                            c.name}
                                    </option>
                                ))}
                            </select>
                        </label>
                        <label className="grid gap-2 sm:col-span-2">
                            Mô tả
                            <textarea
                                className="min-h-28 rounded-md border p-3"
                                maxLength={10000}
                                value={data.description}
                                onChange={(e) =>
                                    setData('description', e.target.value)
                                }
                            />
                        </label>
                    </section>
                    <Variants
                        review={review}
                        options={data.options}
                        variants={data.variants}
                        change={(options, variants) =>
                            setData({ ...data, options, variants })
                        }
                    />
                    <MediaEditor
                        limits={limits}
                        items={data.media}
                        review={review}
                        change={(media) => setData('media', media)}
                    />
                </fieldset>
                {!review && (
                    <>
                        {Object.entries(form.errors).map(([field, error]) => (
                            <p
                                key={field}
                                role="alert"
                                className="text-sm text-destructive"
                            >
                                {field}: {error}
                            </p>
                        ))}
                        <p className="text-sm text-muted-foreground">
                            Sản phẩm chỉ hiển thị sau khi được duyệt. Lưu thay
                            đổi sẽ ẩn bản đang bán.
                        </p>
                        <div className="flex justify-end gap-2">
                            <Button
                                type="submit"
                                variant="outline"
                                value="DRAFT"
                                disabled={form.processing}
                            >
                                Lưu nháp
                            </Button>
                            <Button
                                type="submit"
                                value="PENDING"
                                disabled={form.processing}
                            >
                                Gửi duyệt
                            </Button>
                        </div>
                    </>
                )}
            </form>
            {product && review && <Review product={product} />}
        </main>
    );
}
