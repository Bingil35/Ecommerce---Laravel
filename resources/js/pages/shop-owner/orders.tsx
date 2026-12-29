import { Head, Link, router } from '@inertiajs/react';
import { ArrowUpRight, ClipboardList, Search } from 'lucide-react';
import { useState } from 'react';
import type { FormEvent } from 'react';
import InventoryPagination from '@/components/inventory/pagination';
import type { InventoryPage } from '@/components/inventory/pagination';
import { FormAlert } from '@/components/shop/form-alert';
import {
    formatDateTime,
    OrderStatusBadge,
} from '@/components/storefront/order-status-badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { formatNumber, formatPrice } from '@/lib/storefront';
import { index, show } from '@/routes/shop-owner/orders';
import type { OrderStatus } from '@/types';
import type { ShopOrder } from '@/types/shop-orders';

type Filters = { status: OrderStatus | null; search: string };

export default function ShopOrders({
    shopName,
    orders,
    filters,
    statuses,
}: {
    shopName: string;
    orders: InventoryPage<ShopOrder> & { total: number };
    filters: Filters;
    statuses: { value: OrderStatus; label: string }[];
}) {
    const [search, setSearch] = useState(filters.search);
    const [loading, setLoading] = useState(false);
    const [error, setError] = useState<string | null>(null);

    function searchOrders(event: FormEvent) {
        event.preventDefault();
        setError(null);
        router.get(
            index.url(),
            {
                status: filters.status ?? undefined,
                search: search.trim() || undefined,
            },
            {
                preserveState: true,
                onStart: () => setLoading(true),
                onFinish: () => setLoading(false),
                onError: () =>
                    setError(
                        'Không thể áp dụng bộ lọc. Vui lòng kiểm tra mã đơn.',
                    ),
            },
        );
    }

    return (
        <main className="mx-auto w-full max-w-7xl space-y-6 px-4 py-6 md:px-8 md:py-8">
            <Head title="Đơn hàng của shop" />
            <header className="flex items-center gap-4">
                <div className="grid size-12 shrink-0 place-items-center rounded-xl bg-blue-100 text-blue-700 dark:bg-blue-950 dark:text-blue-300">
                    <ClipboardList className="size-6" aria-hidden="true" />
                </div>
                <div>
                    <p className="text-sm text-muted-foreground">{shopName}</p>
                    <h1 className="text-2xl font-semibold tracking-tight md:text-3xl">
                        Đơn hàng của shop
                    </h1>
                </div>
            </header>

            <section
                aria-label="Danh sách đơn hàng"
                className="overflow-hidden rounded-xl border bg-card shadow-sm"
            >
                <div className="flex flex-wrap items-center justify-between gap-3 border-b px-4 py-4 sm:px-6">
                    <p className="text-sm font-medium" aria-live="polite">
                        {formatNumber(orders.total)} đơn hàng
                    </p>
                    <form
                        role="search"
                        onSubmit={searchOrders}
                        className="flex w-full items-center gap-2 sm:w-auto"
                    >
                        <div className="relative flex-1">
                            <Search
                                aria-hidden="true"
                                className="pointer-events-none absolute top-1/2 left-3 size-4 -translate-y-1/2 text-muted-foreground"
                            />
                            <Input
                                aria-label="Mã đơn hàng"
                                placeholder="Nhập mã đơn hàng"
                                value={search}
                                onChange={(event) =>
                                    setSearch(event.target.value)
                                }
                                maxLength={80}
                                className="pl-9 sm:w-56"
                            />
                        </div>
                        <Button
                            type="submit"
                            variant="outline"
                            disabled={loading}
                        >
                            Tìm kiếm
                        </Button>
                    </form>
                </div>

                <nav
                    aria-label="Lọc theo trạng thái"
                    className="flex gap-1 overflow-x-auto border-b px-4 pt-2 sm:px-6"
                >
                    {[{ value: null, label: 'Tất cả' }, ...statuses].map(
                        ({ value, label }) => (
                            <Link
                                key={value ?? 'all'}
                                aria-current={
                                    filters.status === value
                                        ? 'page'
                                        : undefined
                                }
                                className="shrink-0 border-b-2 border-transparent px-3 py-3 text-sm font-medium text-muted-foreground hover:text-foreground aria-[current=page]:border-blue-600 aria-[current=page]:text-blue-700 dark:aria-[current=page]:text-blue-300"
                                href={index({
                                    query: {
                                        status: value ?? undefined,
                                        search: filters.search || undefined,
                                    },
                                })}
                            >
                                {label}
                            </Link>
                        ),
                    )}
                </nav>

                {error && (
                    <div className="px-4 pt-4 sm:px-6">
                        <FormAlert message={error} />
                    </div>
                )}
                {orders.data.length === 0 ? (
                    <div className="flex flex-col items-center gap-3 px-4 py-14 text-center">
                        <ClipboardList
                            className="size-8 text-muted-foreground"
                            aria-hidden="true"
                        />
                        <p className="font-medium">
                            {filters.status || filters.search
                                ? 'Không có đơn phù hợp.'
                                : 'Shop chưa có đơn hàng.'}
                        </p>
                        {(filters.status || filters.search) && (
                            <Button asChild variant="outline" size="sm">
                                <Link href={index()}>Xóa bộ lọc</Link>
                            </Button>
                        )}
                    </div>
                ) : (
                    <div className="overflow-x-auto">
                        <table className="w-full text-left text-sm">
                            <caption className="sr-only">
                                Các đơn thuộc cửa hàng {shopName}
                            </caption>
                            <thead className="bg-muted/40 text-xs text-muted-foreground">
                                <tr className="[&>th]:px-4 [&>th]:py-3 sm:[&>th]:px-6">
                                    <th scope="col">Mã đơn</th>
                                    <th
                                        scope="col"
                                        className="hidden md:table-cell"
                                    >
                                        Người nhận
                                    </th>
                                    <th scope="col">Trạng thái</th>
                                    <th
                                        scope="col"
                                        className="hidden text-right sm:table-cell"
                                    >
                                        Tổng tiền
                                    </th>
                                    <th scope="col">
                                        <span className="sr-only">
                                            Chi tiết
                                        </span>
                                    </th>
                                </tr>
                            </thead>
                            <tbody>
                                {orders.data.map((order) => (
                                    <tr
                                        key={order.id}
                                        className="border-t hover:bg-muted/30 [&>td]:px-4 [&>td]:py-3 sm:[&>td]:px-6"
                                    >
                                        <td>
                                            <Link
                                                href={show(order.id)}
                                                className="font-semibold text-blue-700 hover:underline dark:text-blue-300"
                                            >
                                                {order.code}
                                            </Link>
                                            <div className="text-xs text-muted-foreground">
                                                {formatDateTime(
                                                    order.createdAt,
                                                )}
                                            </div>
                                            <div className="mt-1 text-xs text-muted-foreground sm:hidden">
                                                {formatPrice(order.total)}
                                            </div>
                                        </td>
                                        <td className="hidden md:table-cell">
                                            <div>{order.recipient ?? '—'}</div>
                                            <div className="text-xs text-muted-foreground">
                                                {formatNumber(order.itemCount)}{' '}
                                                sản phẩm
                                            </div>
                                        </td>
                                        <td>
                                            <OrderStatusBadge
                                                status={order.status}
                                                label={order.statusLabel}
                                            />
                                        </td>
                                        <td className="hidden text-right font-medium whitespace-nowrap tabular-nums sm:table-cell">
                                            {formatPrice(order.total)}
                                        </td>
                                        <td className="text-right">
                                            <Button
                                                asChild
                                                variant="ghost"
                                                size="icon"
                                                className="size-8"
                                            >
                                                <Link
                                                    href={show(order.id)}
                                                    aria-label={`Xem chi tiết đơn ${order.code}`}
                                                >
                                                    <ArrowUpRight aria-hidden="true" />
                                                </Link>
                                            </Button>
                                        </td>
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                    </div>
                )}
                {orders.last_page > 1 && (
                    <div className="border-t px-4 py-3 sm:px-6">
                        <InventoryPagination page={orders} />
                    </div>
                )}
            </section>
        </main>
    );
}
