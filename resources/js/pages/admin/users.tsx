import { Head, usePage } from '@inertiajs/react';
import { useState } from 'react';
import ManagementFilters from '@/components/admin/management-filters';
import StatusDialog from '@/components/admin/status-dialog';
import Pagination from '@/components/inventory/pagination';
import type { InventoryPage } from '@/components/inventory/pagination';
import { Button } from '@/components/ui/button';
import { useAdminFeedback } from '@/hooks/use-admin-feedback';
import { index, status } from '@/routes/admin/users';
import { roles, userStatuses } from '@/types/admin-management';
import type { Filters, ManagedUser } from '@/types/admin-management';

export default function Users({
    users,
    filters,
}: {
    users: InventoryPage<ManagedUser>;
    filters: Filters;
}) {
    useAdminFeedback();
    const { auth } = usePage().props;
    const [selected, setSelected] = useState<ManagedUser | null>(null);
    return (
        <main className="min-w-0 space-y-5 p-4 md:p-6">
            <Head title="Quản lý tài khoản" />
            <h1 className="text-2xl font-semibold">Quản lý tài khoản</h1>
            <ManagementFilters
                url={index.url()}
                filters={filters}
                states={userStatuses}
                withRoles
            />
            {users.data.length === 0 ? (
                <p className="rounded-xl border border-dashed p-8 text-center text-muted-foreground">
                    Không có tài khoản phù hợp.
                </p>
            ) : (
                <div className="overflow-x-auto rounded-xl border">
                    <table className="w-full text-left text-sm">
                        <thead className="bg-muted/50">
                            <tr className="[&>th]:p-3">
                                <th>Tài khoản</th>
                                <th>Vai trò</th>
                                <th>Trạng thái</th>
                                <th>Thao tác</th>
                            </tr>
                        </thead>
                        <tbody className="divide-y">
                            {users.data.map((user) => (
                                <tr key={user.id} className="[&>td]:p-3">
                                    <td>
                                        <p className="font-medium">
                                            {user.name}
                                        </p>
                                        <p className="text-muted-foreground">
                                            {user.email}
                                        </p>
                                    </td>
                                    <td>
                                        {user.roles
                                            .map((role) => roles[role])
                                            .join(', ') || 'Chưa có vai trò'}
                                    </td>
                                    <td>
                                        {userStatuses[user.status] ??
                                            'Không xác định'}
                                    </td>
                                    <td>
                                        <Button
                                            variant="outline"
                                            size="sm"
                                            onClick={() => setSelected(user)}
                                        >
                                            Chi tiết
                                        </Button>
                                    </td>
                                </tr>
                            ))}
                        </tbody>
                    </table>
                </div>
            )}
            <Pagination page={users} />
            {selected && (
                <StatusDialog
                    key={selected.id}
                    title={selected.name}
                    current={selected.status}
                    version={selected.version}
                    states={userStatuses}
                    allowed={selected.allowed_statuses}
                    url={status.url(selected.id)}
                    readOnly={selected.id === auth.user.id}
                    close={() => setSelected(null)}
                >
                    <dl className="grid grid-cols-1 gap-x-4 gap-y-2 text-sm sm:grid-cols-[auto_1fr] [&>dd]:min-w-0 [&>dt]:font-medium">
                        <dt>Email</dt>
                        <dd className="break-all">{selected.email}</dd>
                        <dt>Trạng thái</dt>
                        <dd>{userStatuses[selected.status]}</dd>
                        <dt>Xác minh email</dt>
                        <dd>
                            {selected.email_verified_at
                                ? 'Đã xác minh'
                                : 'Chưa xác minh'}
                        </dd>
                        <dt>Ngày tạo</dt>
                        <dd>
                            {selected.created_at
                                ? new Date(selected.created_at).toLocaleString(
                                      'vi-VN',
                                  )
                                : 'Chưa có'}
                        </dd>
                        <dt>Đăng nhập gần nhất</dt>
                        <dd>
                            {selected.last_login_at
                                ? new Date(
                                      selected.last_login_at,
                                  ).toLocaleString('vi-VN')
                                : 'Chưa có'}
                        </dd>
                    </dl>
                </StatusDialog>
            )}
        </main>
    );
}
