import { useForm } from '@inertiajs/react';
import { useState } from 'react';
import { toast } from 'sonner';
import type { Item } from '@/components/catalog/item-editor';
import Pagination from '@/components/inventory/pagination';
import type { InventoryPage } from '@/components/inventory/pagination';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogHeader,
    DialogTitle,
    DialogFooter,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { index, labels } from '@/routes/admin/catalog';

type Product = {
    id: string;
    name: string;
    slug: string;
    shop_name: string;
    brand_id: string | null;
};
export type ProductsProps = {
    products: InventoryPage<Product>;
    assignments: Record<string, string[]>;
    search: string;
    sections: { brands: Item[]; product_tags: Item[] };
};

function AssignmentEditor({
    product,
    sections,
    assignments,
    onClose,
}: Pick<ProductsProps, 'sections' | 'assignments'> & {
    product: Product;
    onClose: () => void;
}) {
    const form = useForm({
        tag_ids: assignments[product.id] ?? [],
        brand_id: product.brand_id ?? '',
        original_tag_ids: assignments[product.id] ?? [],
        original_brand_id: product.brand_id,
    });
    return (
        <Dialog
            open
            onOpenChange={(open) => {
                if (!open && !form.processing) onClose();
            }}
        >
            <DialogContent className="max-h-[90dvh] overflow-y-auto">
                <DialogHeader>
                    <DialogTitle>{product.name}</DialogTitle>
                    <DialogDescription>
                        Chọn nhiều nhãn hoặc bỏ chọn để gỡ nhãn khỏi sản phẩm.
                    </DialogDescription>
                </DialogHeader>
                <form
                    className="grid gap-5 text-sm"
                    onSubmit={(e) => {
                        e.preventDefault();
                        form.put(labels.url(product.id), {
                            preserveScroll: true,
                            onSuccess: () => {
                                toast.success('Đã lưu phân loại.');
                                onClose();
                            },
                        });
                    }}
                >
                    <label className="grid gap-2 font-medium">
                        Thương hiệu
                        <select
                            value={form.data.brand_id}
                            onChange={(e) =>
                                form.setData('brand_id', e.target.value)
                            }
                            className="h-9 w-full rounded-md border bg-background px-2"
                        >
                            <option value="">Không có thương hiệu</option>
                            {sections.brands.map((b) => (
                                <option key={b.id} value={b.id}>
                                    {b.name}
                                    {b.status === 'ACTIVE' ? '' : ' · Đã ẩn'}
                                </option>
                            ))}
                        </select>
                    </label>
                    <fieldset className="space-y-3">
                        <legend className="font-medium">Nhãn sản phẩm</legend>
                        {sections.product_tags.length === 0 && (
                            <p>Chưa có nhãn.</p>
                        )}
                        {sections.product_tags.map((t) => (
                            <label
                                key={t.id}
                                className="flex items-center gap-2"
                            >
                                <input
                                    type="checkbox"
                                    checked={form.data.tag_ids.includes(t.id)}
                                    onChange={(e) =>
                                        form.setData(
                                            'tag_ids',
                                            e.target.checked
                                                ? [...form.data.tag_ids, t.id]
                                                : form.data.tag_ids.filter(
                                                      (id) => id !== t.id,
                                                  ),
                                        )
                                    }
                                />
                                {t.name}
                                {t.status === 'ACTIVE' ? '' : ' · Đã ẩn'}
                            </label>
                        ))}
                    </fieldset>
                    {Object.values(form.errors).map((error) => (
                        <p
                            key={error}
                            role="alert"
                            className="text-destructive"
                        >
                            {error}
                        </p>
                    ))}
                    <DialogFooter>
                        <Button disabled={form.processing}>
                            Lưu phân loại
                        </Button>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    );
}

export default function ProductLabels({
    products,
    assignments,
    sections,
    search,
}: ProductsProps) {
    const [product, setProduct] = useState<Product | null>(null);
    return (
        <>
            <form action={index.url()} className="flex max-w-lg gap-2">
                <input type="hidden" name="tab" value="products" />
                <Input
                    name="search"
                    type="search"
                    defaultValue={search}
                    aria-label="Tìm sản phẩm"
                    placeholder="Tên sản phẩm, slug hoặc cửa hàng"
                />
                <Button>Tìm</Button>
            </form>
            <div className="divide-y rounded-xl border text-sm">
                {products.data.length === 0 && (
                    <p className="p-5 text-muted-foreground">
                        Không có sản phẩm phù hợp.
                    </p>
                )}
                {products.data.map((p) => (
                    <div
                        key={p.id}
                        className="flex flex-wrap items-center justify-between gap-3 p-4"
                    >
                        <div>
                            <h3 className="font-medium">{p.name}</h3>
                            <p className="text-xs text-muted-foreground">
                                {p.shop_name} · {p.slug}
                            </p>
                            <div className="mt-1 flex flex-wrap gap-1">
                                {p.brand_id && (
                                    <Badge variant="outline">
                                        {
                                            sections.brands.find(
                                                (b) => b.id === p.brand_id,
                                            )?.name
                                        }
                                    </Badge>
                                )}
                                {sections.product_tags
                                    .filter((t) =>
                                        assignments[p.id]?.includes(t.id),
                                    )
                                    .map((t) => (
                                        <Badge key={t.id} variant="secondary">
                                            {t.name}
                                        </Badge>
                                    ))}
                            </div>
                        </div>
                        <Button
                            variant="outline"
                            size="sm"
                            onClick={() => setProduct(p)}
                        >
                            Gán thương hiệu và nhãn
                        </Button>
                    </div>
                ))}
            </div>
            <Pagination page={products} />
            {product && (
                <AssignmentEditor
                    product={product}
                    assignments={assignments}
                    sections={sections}
                    onClose={() => setProduct(null)}
                />
            )}
        </>
    );
}
