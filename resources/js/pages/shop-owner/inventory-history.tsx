import { Head, Link } from '@inertiajs/react';
import { ArrowLeft } from 'lucide-react';
import type { InventoryItem } from '@/components/inventory/adjust-stock';
import InventoryPagination from '@/components/inventory/pagination';
import type { InventoryPage } from '@/components/inventory/pagination';
import { Button } from '@/components/ui/button';

type Movement = {
    id: number;
    actor_name: string;
    type: 'adjustment' | 'import' | 'checkout' | 'cancel' | 'sale';
    reason: string;
    quantity_before: number;
    quantity_after: number;
    reserved_before: number;
    reserved_after: number;
    low_stock_threshold: number | null;
    created_at: string;
};

const types: Record<Movement['type'], string> = {
    adjustment: 'Cập nhật tồn kho',
    import: 'Nhập từ tệp',
    checkout: 'Giữ hàng',
    cancel: 'Trả hàng giữ (đơn bị hủy)',
    sale: 'Bán hàng (đã giao)',
};

const dateFormat = new Intl.DateTimeFormat('vi-VN', {
    dateStyle: 'short',
    timeStyle: 'short',
    timeZone: 'Asia/Ho_Chi_Minh',
});

export default function InventoryHistory({
    variant,
    movements,
    inventoryUrl,
}: {
    variant: InventoryItem;
    movements: InventoryPage<Movement>;
    inventoryUrl: string;
}) {
    return (
        <main className="flex flex-col items-start gap-5 p-4 md:p-6">
            <Head title="Lịch sử tồn kho" />
            <Button asChild variant="ghost">
                <Link href={inventoryUrl}>
                    <ArrowLeft aria-hidden="true" /> Quản lý tồn kho
                </Link>
            </Button>
            <header>
                <h1 className="text-2xl font-semibold">Lịch sử tồn kho</h1>
                <p className="mt-1 text-sm text-muted-foreground">
                    {variant.product_name} · {variant.sku}
                </p>
            </header>

            {movements.data.length === 0 ? (
                <p className="w-full rounded-lg border p-6 text-sm text-muted-foreground">
                    Chưa ghi nhận biến động cho biến thể này.
                </p>
            ) : (
                <div className="w-full overflow-x-auto rounded-lg border">
                    <table className="w-full text-left text-sm">
                        <caption className="sr-only">
                            Lịch sử cập nhật tồn kho theo thứ tự mới nhất
                        </caption>
                        <thead className="bg-muted/50">
                            <tr className="[&>th]:px-4 [&>th]:py-3">
                                <th scope="col">Thời gian (GMT+7)</th>
                                <th scope="col">Người thao tác</th>
                                <th scope="col">Thao tác / lý do</th>
                                <th scope="col">Trong kho</th>
                                <th scope="col">Khả dụng</th>
                                <th scope="col">Ngưỡng sau cập nhật</th>
                            </tr>
                        </thead>
                        <tbody>
                            {movements.data.map((movement) => (
                                <tr
                                    key={movement.id}
                                    className="border-t align-top [&>td]:px-4 [&>td]:py-3"
                                >
                                    <td className="whitespace-nowrap">
                                        <time dateTime={movement.created_at}>
                                            {dateFormat.format(
                                                new Date(movement.created_at),
                                            )}
                                        </time>
                                    </td>
                                    <td>{movement.actor_name}</td>
                                    <td>
                                        <div className="font-medium">
                                            {types[movement.type]}
                                        </div>
                                        <div className="max-w-sm wrap-anywhere text-muted-foreground">
                                            {movement.reason}
                                        </div>
                                    </td>
                                    <td className="whitespace-nowrap tabular-nums">
                                        {movement.quantity_before} →{' '}
                                        {movement.quantity_after}
                                    </td>
                                    <td className="whitespace-nowrap tabular-nums">
                                        {Math.max(
                                            0,
                                            movement.quantity_before -
                                                movement.reserved_before,
                                        )}{' '}
                                        →{' '}
                                        {Math.max(
                                            0,
                                            movement.quantity_after -
                                                movement.reserved_after,
                                        )}
                                    </td>
                                    <td>
                                        {movement.low_stock_threshold ?? 'Tắt'}
                                    </td>
                                </tr>
                            ))}
                        </tbody>
                    </table>
                </div>
            )}
            <div className="w-full">
                <InventoryPagination page={movements} />
            </div>
        </main>
    );
}
