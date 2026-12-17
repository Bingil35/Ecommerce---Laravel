import { Head, Link } from '@inertiajs/react';
import { ArrowLeft } from 'lucide-react';
import { useState } from 'react';
import AdjustStock from '@/components/inventory/adjust-stock';
import type { InventoryItem } from '@/components/inventory/adjust-stock';
import InventoryPagination from '@/components/inventory/pagination';
import type { InventoryPage } from '@/components/inventory/pagination';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { useFlashToast } from '@/hooks/use-flash-toast';
import { index as products } from '@/routes/shop-owner/products';
import { history, index } from '@/routes/shop-owner/products/inventory';

export default function Inventory({
    inventory,
    lowStock,
}: {
    inventory: InventoryPage<InventoryItem>;
    lowStock: boolean;
}) {
    useFlashToast();
    const [selected, setSelected] = useState<InventoryItem | null>(null);

    return (
        <main className="flex flex-col items-start gap-5 p-4 md:p-6">
            <Head title="Quản lý tồn kho" />
            <Button asChild variant="ghost">
                <Link href={products()}>
                    <ArrowLeft aria-hidden="true" /> Danh mục sản phẩm
                </Link>
            </Button>
            <header className="flex w-full flex-wrap items-center justify-between gap-3">
                <h1
                    id="inventory-title"
                    tabIndex={-1}
                    className="text-2xl font-semibold"
                >
                    Quản lý tồn kho
                </h1>
                <nav aria-label="Lọc tồn kho" className="flex flex-wrap gap-2">
                    <Button
                        asChild
                        size="sm"
                        variant={lowStock ? 'outline' : 'default'}
                    >
                        <Link
                            href={index()}
                            aria-current={!lowStock ? 'page' : undefined}
                        >
                            Tất cả biến thể
                        </Link>
                    </Button>
                    <Button
                        asChild
                        size="sm"
                        variant={lowStock ? 'default' : 'outline'}
                    >
                        <Link
                            href={index({ query: { low_stock: 1 } })}
                            aria-current={lowStock ? 'page' : undefined}
                        >
                            Tồn thấp
                        </Link>
                    </Button>
                </nav>
            </header>
            {inventory.data.length === 0 ? (
                <div className="w-full rounded-lg border p-6 text-sm text-muted-foreground">
                    {lowStock
                        ? 'Không có biến thể nào chạm ngưỡng cảnh báo.'
                        : 'Chưa có biến thể sản phẩm.'}
                </div>
            ) : (
                <div className="w-full overflow-x-auto rounded-lg border">
                    <table className="w-full text-left text-sm">
                        <caption className="sr-only">
                            Số lượng tồn kho theo biến thể
                        </caption>
                        <thead className="bg-muted/50">
                            <tr className="[&>th]:px-4 [&>th]:py-3">
                                <th scope="col">Sản phẩm / SKU</th>
                                <th scope="col">Trong kho</th>
                                <th scope="col">Đang giữ</th>
                                <th scope="col">Khả dụng</th>
                                <th scope="col">Ngưỡng</th>
                                <th scope="col">Thao tác</th>
                            </tr>
                        </thead>
                        <tbody>
                            {inventory.data.map((item) => (
                                <tr
                                    key={item.variant_id}
                                    className="border-t [&>td]:px-4 [&>td]:py-3"
                                >
                                    <td>
                                        <div className="font-medium">
                                            {item.product_name}
                                        </div>
                                        <div className="text-muted-foreground">
                                            {item.sku}
                                        </div>
                                        {Boolean(item.archived) && (
                                            <Badge variant="secondary">
                                                Đã lưu trữ
                                            </Badge>
                                        )}
                                    </td>
                                    <td className="tabular-nums">
                                        {item.quantity}
                                    </td>
                                    <td className="tabular-nums">
                                        {item.reserved_quantity}
                                    </td>
                                    <td className="font-semibold tabular-nums">
                                        <div>{item.available_quantity}</div>
                                        {!item.archived &&
                                            Boolean(item.low_stock) && (
                                                <Badge variant="destructive">
                                                    Tồn thấp
                                                </Badge>
                                            )}
                                    </td>
                                    <td className="tabular-nums">
                                        {item.low_stock_threshold ?? 'Tắt'}
                                    </td>
                                    <td>
                                        <div className="flex flex-wrap gap-2">
                                            {!item.archived && (
                                                <Button
                                                    id={
                                                        'adjust-' +
                                                        item.variant_id
                                                    }
                                                    variant="outline"
                                                    size="sm"
                                                    onClick={() =>
                                                        setSelected(item)
                                                    }
                                                >
                                                    Cập nhật
                                                </Button>
                                            )}
                                            <Button
                                                asChild
                                                variant="ghost"
                                                size="sm"
                                            >
                                                <Link
                                                    href={history(
                                                        item.variant_id,
                                                        {
                                                            query: {
                                                                ...(lowStock
                                                                    ? {
                                                                          low_stock: 1,
                                                                      }
                                                                    : {}),
                                                                ...(inventory.current_page >
                                                                1
                                                                    ? {
                                                                          inventory_page:
                                                                              inventory.current_page,
                                                                      }
                                                                    : {}),
                                                            },
                                                        },
                                                    )}
                                                >
                                                    Lịch sử
                                                </Link>
                                            </Button>
                                        </div>
                                    </td>
                                </tr>
                            ))}
                        </tbody>
                    </table>
                </div>
            )}
            <div className="w-full">
                <InventoryPagination page={inventory} />
            </div>
            {selected && (
                <AdjustStock
                    key={selected.variant_id}
                    item={selected}
                    onClose={() => setSelected(null)}
                />
            )}
        </main>
    );
}
