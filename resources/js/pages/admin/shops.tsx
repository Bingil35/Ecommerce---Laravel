import { Head } from '@inertiajs/react';
import { useState } from 'react';
import ManagementFilters from '@/components/admin/management-filters';
import StatusDialog from '@/components/admin/status-dialog';
import Pagination from '@/components/inventory/pagination';
import type { InventoryPage } from '@/components/inventory/pagination';
import { Button } from '@/components/ui/button';
import { useAdminFeedback } from '@/hooks/use-admin-feedback';
import { index, status } from '@/routes/admin/shops';
import { shopStatuses, userStatuses } from '@/types/admin-management';
import type { Filters, ManagedShop } from '@/types/admin-management';

export default function Shops({
    shops,
    filters,
}: {
    shops: InventoryPage<ManagedShop>;
    filters: Filters;
}) {
    useAdminFeedback();
    const [selected, setSelected] = useState<ManagedShop | null>(null);
    return (
        <main className="min-w-0 space-y-5 p-4 md:p-6">
            <Head title="Quản lý cửa hàng" />
            <h1 className="text-2xl font-semibold">Quản lý cửa hàng</h1>
            <ManagementFilters
                url={index.url()}
                filters={filters}
                states={shopStatuses}
                placeholder="Nhập tên shop hoặc email chủ shop"
            />
            {shops.data.length === 0 ? (
                <p className="rounded-xl border border-dashed p-8 text-center text-muted-foreground">
                    Không có cửa hàng phù hợp.
                </p>
            ) : (
                <div className="overflow-x-auto rounded-xl border">
                    <table className="w-full text-left text-sm">
                        <thead className="bg-muted/50">
                            <tr className="[&>th]:p-3">
                                <th>Cửa hàng</th>
                                <th>Chủ cửa hàng</th>
                                <th>Trạng thái</th>
                                <th>Thao tác</th>
                            </tr>
                        </thead>
                        <tbody className="divide-y">
                            {shops.data.map((shop) => (
                                <tr key={shop.id} className="[&>td]:p-3">
                                    <td>
                                        <p className="font-medium">
                                            {shop.shop_name}
                                        </p>
                                        <p className="text-muted-foreground">
                                            {shop.slug}
                                        </p>
                                    </td>
                                    <td>
                                        {shop.owner?.name ?? 'Tài khoản đã xóa'}
                                        <p className="text-muted-foreground">
                                            {shop.owner?.email}
                                        </p>
                                    </td>
                                    <td>{shopStatuses[shop.status]}</td>
                                    <td>
                                        <Button
                                            variant="outline"
                                            size="sm"
                                            onClick={() => setSelected(shop)}
                                        >
                                            Chi tiết và xét duyệt
                                        </Button>
                                    </td>
                                </tr>
                            ))}
                        </tbody>
                    </table>
                </div>
            )}
            <Pagination page={shops} />
            {selected && (
                <StatusDialog
                    key={selected.id}
                    title={selected.shop_name}
                    current={selected.status}
                    version={selected.version}
                    states={shopStatuses}
                    allowed={selected.allowed_statuses}
                    noteStates={['REJECTED', 'SUSPENDED', 'CLOSED']}
                    url={status.url(selected.id)}
                    close={() => setSelected(null)}
                >
                    <dl className="grid grid-cols-1 gap-x-4 gap-y-2 text-sm sm:grid-cols-[auto_1fr] [&>dd]:min-w-0 [&>dt]:font-medium">
                        <dt>Chủ cửa hàng</dt>
                        <dd>{selected.owner?.name ?? 'Tài khoản đã xóa'}</dd>
                        <dt>Tài khoản chủ</dt>
                        <dd>
                            {selected.owner
                                ? userStatuses[selected.owner.status]
                                : 'Không còn'}
                        </dd>
                        <dt>Điện thoại</dt>
                        <dd>{selected.phone ?? 'Chưa có'}</dd>
                        <dt>Email liên hệ</dt>
                        <dd className="break-all">
                            {selected.email ?? 'Chưa có'}
                        </dd>
                        <dt>Địa chỉ</dt>
                        <dd>
                            {selected.address ??
                                ([
                                    selected.address_detail,
                                    selected.address_ward,
                                    selected.address_province,
                                ]
                                    .filter(Boolean)
                                    .join(', ') ||
                                    'Chưa có')}
                        </dd>
                        <dt>Ghi chú hiện tại</dt>
                        <dd>{selected.review_note ?? 'Chưa có'}</dd>
                    </dl>
                </StatusDialog>
            )}
        </main>
    );
}
