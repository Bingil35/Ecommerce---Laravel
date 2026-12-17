import { Link, router, useForm } from '@inertiajs/react';
import { useRef, useState } from 'react';
import Pagination from '@/components/inventory/pagination';
import type { InventoryPage } from '@/components/inventory/pagination';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { bulk, show } from '@/routes/admin/product-reviews';

export type PendingProduct = {
    id: string;
    name: string;
    shop_name: string;
    revision: number;
    variant_count: number;
};

export default function ProductReviews({
    products,
}: {
    products: InventoryPage<PendingProduct>;
}) {
    const [selected, setIds] = useState<string[]>([]);
    const ids = selected.filter((id) =>
        products.data.some((product) => product.id === id),
    );
    const [decision, setDecision] = useState<'ACTIVE' | 'REJECTED' | null>(
        null,
    );
    const sending = useRef(false);
    const form = useForm<{
        status: 'ACTIVE' | 'REJECTED';
        note: string;
        products: { id: string; revision: number }[];
    }>({ status: 'ACTIVE', note: '', products: [] });
    const stale = form.data.products.some(
        ({ id, revision }) =>
            !products.data.some(
                (product) => product.id === id && product.revision === revision,
            ),
    );
    function prepare(status: 'ACTIVE' | 'REJECTED') {
        form.clearErrors();
        form.setData({
            status,
            note: '',
            products: products.data
                .filter((product) => ids.includes(product.id))
                .map(({ id, revision }) => ({ id, revision })),
        });
        setDecision(status);
    }
    function submit() {
        if (
            sending.current ||
            stale ||
            form.processing ||
            !form.data.products.length
        )
            return;
        sending.current = true;
        form.patch(bulk.url(), {
            preserveScroll: true,
            onSuccess: () => {
                setDecision(null);
                setIds([]);
            },
            onFinish: () => {
                sending.current = false;
            },
        });
    }
    return (
        <section className="space-y-4">
            {products.data.length === 0 ? (
                <p className="rounded-xl border border-dashed p-8 text-center text-muted-foreground">
                    Không có sản phẩm chờ duyệt phù hợp.
                </p>
            ) : (
                <>
                    {ids.length > 0 && (
                        <div className="flex flex-wrap items-center gap-3 rounded-lg bg-muted p-3 text-sm">
                            <span>Đã chọn {ids.length} sản phẩm</span>
                            <Button
                                disabled={form.processing}
                                onClick={() => prepare('ACTIVE')}
                            >
                                Duyệt đã chọn
                            </Button>
                            <Button
                                variant="destructive"
                                disabled={form.processing}
                                onClick={() => prepare('REJECTED')}
                            >
                                Từ chối đã chọn
                            </Button>
                        </div>
                    )}
                    <div className="overflow-x-auto rounded-xl border">
                        <table className="w-full text-left text-sm">
                            <thead className="bg-muted/50">
                                <tr className="[&>th]:p-3">
                                    <th>
                                        <input
                                            type="checkbox"
                                            aria-label="Chọn cả trang"
                                            checked={
                                                ids.length ===
                                                products.data.length
                                            }
                                            disabled={form.processing}
                                            onChange={(event) =>
                                                setIds(
                                                    event.target.checked
                                                        ? products.data.map(
                                                              (product) =>
                                                                  product.id,
                                                          )
                                                        : [],
                                                )
                                            }
                                        />
                                    </th>
                                    <th>Sản phẩm</th>
                                    <th>Cửa hàng</th>
                                    <th>Biến thể</th>
                                    <th>Thao tác</th>
                                </tr>
                            </thead>
                            <tbody className="divide-y">
                                {products.data.map((product) => (
                                    <tr key={product.id} className="[&>td]:p-3">
                                        <td>
                                            <input
                                                type="checkbox"
                                                aria-label={`Chọn ${product.name}`}
                                                checked={ids.includes(
                                                    product.id,
                                                )}
                                                disabled={form.processing}
                                                onChange={(event) =>
                                                    setIds(
                                                        event.target.checked
                                                            ? [
                                                                  ...ids,
                                                                  product.id,
                                                              ]
                                                            : ids.filter(
                                                                  (id) =>
                                                                      id !==
                                                                      product.id,
                                                              ),
                                                    )
                                                }
                                            />
                                        </td>
                                        <td className="font-medium">
                                            {product.name}
                                        </td>
                                        <td>{product.shop_name}</td>
                                        <td>{product.variant_count}</td>
                                        <td>
                                            <Button
                                                variant="outline"
                                                size="sm"
                                                asChild
                                            >
                                                <Link href={show(product.id)}>
                                                    Chi tiết và duyệt
                                                </Link>
                                            </Button>
                                        </td>
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                    </div>
                </>
            )}
            <Pagination page={products} />
            <Dialog
                open={decision !== null}
                onOpenChange={(open) => {
                    if (!open && !sending.current) setDecision(null);
                }}
            >
                <DialogContent
                    onEscapeKeyDown={(event) => {
                        if (sending.current) event.preventDefault();
                    }}
                    onInteractOutside={(event) => {
                        if (sending.current) event.preventDefault();
                    }}
                >
                    <DialogHeader className="pr-6 text-left">
                        <DialogTitle>
                            {decision === 'ACTIVE'
                                ? 'Duyệt sản phẩm đã chọn'
                                : 'Từ chối sản phẩm đã chọn'}
                        </DialogTitle>
                        <DialogDescription>
                            Áp dụng cho {form.data.products.length} sản phẩm.
                            Nếu một sản phẩm đã thay đổi hoặc không hợp lệ, toàn
                            bộ lượt duyệt sẽ được hủy.
                        </DialogDescription>
                    </DialogHeader>
                    <label className="grid gap-1 text-sm">
                        Lý do{' '}
                        {decision === 'REJECTED'
                            ? '(bắt buộc)'
                            : '(không bắt buộc)'}
                        <textarea
                            className="min-h-20 rounded-md border border-input bg-background p-3"
                            maxLength={1000}
                            value={form.data.note}
                            disabled={form.processing}
                            onChange={(event) =>
                                form.setData('note', event.target.value)
                            }
                        />
                    </label>
                    {Object.entries(form.errors).map(([field, error]) => (
                        <p
                            key={field}
                            role="alert"
                            className="text-sm text-destructive"
                        >
                            {error}
                        </p>
                    ))}
                    {Object.keys(form.errors).length > 0 && (
                        <Button
                            variant="outline"
                            disabled={form.processing}
                            onClick={() => {
                                setDecision(null);
                                setIds([]);
                                router.reload();
                            }}
                        >
                            Tải lại danh sách
                        </Button>
                    )}
                    <DialogFooter>
                        <Button
                            variant="outline"
                            disabled={form.processing}
                            onClick={() => setDecision(null)}
                        >
                            Hủy
                        </Button>
                        <Button
                            variant={
                                decision === 'REJECTED'
                                    ? 'destructive'
                                    : 'default'
                            }
                            disabled={
                                form.processing ||
                                stale ||
                                (decision === 'REJECTED' &&
                                    !form.data.note.trim())
                            }
                            onClick={submit}
                        >
                            {form.processing ? 'Đang xử lý…' : 'Xác nhận'}
                        </Button>
                    </DialogFooter>
                </DialogContent>
            </Dialog>
        </section>
    );
}
