import { Link, router } from '@inertiajs/react';
import { Plus, Trash2 } from 'lucide-react';
import { useState } from 'react';
import { toast } from 'sonner';
import Pagination from '@/components/inventory/pagination';
import type { InventoryPage } from '@/components/inventory/pagination';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { productMedia } from '@/routes';
import { show as inspect } from '@/routes/admin/product-reviews';
import {
    bulk,
    create,
    destroy,
    index,
    show,
    status,
} from '@/routes/shop-owner/products';

export const states = {
    DRAFT: 'Bản nháp',
    PENDING: 'Chờ duyệt',
    REJECTED: 'Bị từ chối',
    ACTIVE: 'Đang bán',
    INACTIVE: 'Đã ẩn',
};
const actions = {
    PENDING: 'Gửi duyệt',
    ACTIVE: 'Mở bán',
    INACTIVE: 'Ẩn',
    DELETE: 'Xóa',
};
type Action = keyof typeof actions;
const transitions: Partial<Record<keyof typeof states, Action>> = {
    DRAFT: 'PENDING',
    REJECTED: 'PENDING',
    ACTIVE: 'INACTIVE',
    INACTIVE: 'ACTIVE',
};
export type ProductPage = InventoryPage<{
    id: string;
    name: string;
    slug: string;
    variant_count: number;
    status: keyof typeof states;
    cover_id: string | null;
    shop_name?: string;
    review_note: string | null;
}>;

export default function ProductList({
    products,
    search,
    review = false,
}: {
    products: ProductPage;
    search?: string;
    review?: boolean;
}) {
    const [ids, setIds] = useState<string[]>([]);
    const [busy, setBusy] = useState(false);
    function apply(action: Action, id?: string) {
        if (
            action === 'DELETE' &&
            !window.confirm(
                'Xóa ' +
                    (id ? 1 : ids.length) +
                    ' sản phẩm cùng biến thể, media và dữ liệu tồn kho?',
            )
        )
            return;
        const options = {
            preserveScroll: true,
            onStart: () => setBusy(true),
            onFinish: () => setBusy(false),
            onSuccess: () => setIds([]),
            onError: (errors: Record<string, string>) => {
                toast.error(Object.values(errors)[0]);
            },
        };
        if (!id) router.patch(bulk.url(), { ids, action }, options);
        else if (action === 'DELETE') router.delete(destroy.url(id), options);
        else router.patch(status.url(id), { status: action }, options);
    }
    return (
        <section className="min-w-0 space-y-4">
            {!review && (
                <div className="flex flex-wrap justify-between gap-3">
                    <form className="flex gap-2" action={index.url()}>
                        <Input
                            name="search"
                            type="search"
                            defaultValue={search}
                            placeholder="Tên, đường dẫn hoặc SKU"
                            aria-label="Tìm sản phẩm"
                        />
                        <Button variant="outline">Tìm</Button>
                    </form>
                    <Button asChild>
                        <Link href={create()}>
                            <Plus />
                            Tạo sản phẩm
                        </Link>
                    </Button>
                </div>
            )}
            {ids.length > 0 && (
                <div className="flex flex-wrap items-center gap-2 rounded-lg bg-muted p-3 text-sm">
                    <span>Đã chọn {ids.length}</span>
                    {(Object.keys(actions) as Action[]).map((a) => (
                        <Button
                            key={a}
                            size="sm"
                            variant={a === 'DELETE' ? 'destructive' : 'outline'}
                            disabled={busy}
                            onClick={() => apply(a)}
                        >
                            {actions[a]}
                        </Button>
                    ))}
                </div>
            )}
            {products.data.length === 0 ? (
                <p className="rounded-lg border border-dashed p-8 text-center text-sm text-muted-foreground">
                    {review
                        ? 'Không có sản phẩm chờ duyệt.'
                        : 'Không có sản phẩm phù hợp.'}
                </p>
            ) : (
                <div className="overflow-x-auto rounded-xl border">
                    <table className="w-full text-left text-sm">
                        <thead className="bg-muted/50">
                            <tr className="whitespace-nowrap [&>th]:p-3">
                                {!review && (
                                    <th>
                                        <input
                                            type="checkbox"
                                            aria-label="Chọn cả trang"
                                            checked={
                                                ids.length ===
                                                products.data.length
                                            }
                                            onChange={(e) =>
                                                setIds(
                                                    e.target.checked
                                                        ? products.data.map(
                                                              (p) => p.id,
                                                          )
                                                        : [],
                                                )
                                            }
                                        />
                                    </th>
                                )}
                                <th>Sản phẩm</th>
                                <th>Biến thể</th>
                                <th>Trạng thái</th>
                                <th className="text-right">Thao tác</th>
                            </tr>
                        </thead>
                        <tbody className="divide-y">
                            {products.data.map((p) => {
                                const action = transitions[p.status];
                                const link = review
                                    ? inspect(p.id)
                                    : show(p.id);
                                return (
                                    <tr key={p.id} className="[&>td]:p-3">
                                        {!review && (
                                            <td>
                                                <input
                                                    type="checkbox"
                                                    aria-label={
                                                        'Chọn ' + p.name
                                                    }
                                                    checked={ids.includes(p.id)}
                                                    onChange={(e) =>
                                                        setIds(
                                                            e.target.checked
                                                                ? [...ids, p.id]
                                                                : ids.filter(
                                                                      (id) =>
                                                                          id !==
                                                                          p.id,
                                                                  ),
                                                        )
                                                    }
                                                />
                                            </td>
                                        )}
                                        <td>
                                            <Link
                                                href={link}
                                                className="flex min-w-40 items-center gap-3"
                                            >
                                                {p.cover_id && (
                                                    <img
                                                        className="size-12 rounded-lg object-cover"
                                                        src={productMedia.url(
                                                            p.cover_id,
                                                        )}
                                                        alt=""
                                                    />
                                                )}
                                                <div className="wrap-anywhere">
                                                    <div className="font-medium">
                                                        {p.name}
                                                    </div>
                                                    <div className="text-xs text-muted-foreground">
                                                        {p.shop_name ?? p.slug}
                                                    </div>
                                                </div>
                                            </Link>
                                        </td>
                                        <td>{p.variant_count}</td>
                                        <td>
                                            <Badge
                                                variant={
                                                    p.status === 'REJECTED'
                                                        ? 'destructive'
                                                        : 'secondary'
                                                }
                                            >
                                                {states[p.status]}
                                            </Badge>
                                            {p.review_note && (
                                                <p className="mt-1 max-w-60 text-xs wrap-anywhere">
                                                    {p.review_note}
                                                </p>
                                            )}
                                        </td>
                                        <td>
                                            <div className="flex justify-end gap-1">
                                                <Button
                                                    size="sm"
                                                    variant="outline"
                                                    asChild
                                                >
                                                    <Link href={link}>
                                                        {review
                                                            ? 'Xem và duyệt'
                                                            : 'Xem / sửa'}
                                                    </Link>
                                                </Button>
                                                {!review && action && (
                                                    <Button
                                                        disabled={busy}
                                                        size="sm"
                                                        variant="ghost"
                                                        onClick={() =>
                                                            apply(action, p.id)
                                                        }
                                                    >
                                                        {actions[action]}
                                                    </Button>
                                                )}
                                                {!review && (
                                                    <Button
                                                        disabled={busy}
                                                        variant="ghost"
                                                        size="sm"
                                                        className="text-destructive"
                                                        aria-label={
                                                            'Xóa ' + p.name
                                                        }
                                                        onClick={() =>
                                                            apply(
                                                                'DELETE',
                                                                p.id,
                                                            )
                                                        }
                                                    >
                                                        <Trash2 />
                                                    </Button>
                                                )}
                                            </div>
                                        </td>
                                    </tr>
                                );
                            })}
                        </tbody>
                    </table>
                </div>
            )}
            <Pagination page={products} />
        </section>
    );
}
