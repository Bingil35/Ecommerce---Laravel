import { Head, Link, router, useForm } from '@inertiajs/react';
import { useState } from 'react';
import Pagination from '@/components/inventory/pagination';
import type { InventoryPage } from '@/components/inventory/pagination';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { useFlashToast } from '@/hooks/use-flash-toast';
import {
    audits,
    index,
    release,
    store,
} from '@/routes/admin/coupon-restrictions';

type Row = {
    id: number;
    user_id: number;
    name: string | null;
    email: string | null;
    reason: string | null;
    restricted_at: string | null;
    restricted_by: number | null;
    reviewed_at?: string;
    reviewed_by?: number;
};

export default function Restrictions({
    rows,
    history,
    search,
}: {
    rows: InventoryPage<Row>;
    history: boolean;
    search: string;
}) {
    useFlashToast();
    const [term, setTerm] = useState(search);
    const [loading, setLoading] = useState(false);
    const form = useForm({});
    const restriction = useForm({ email: '', reason: '' });
    const [error, setError] = useState('');
    function lift(row: Row) {
        if (!window.confirm('Gỡ hạn chế voucher cho ' + row.email + '?'))
            return;
        setError('');
        form.put(release.url(row.user_id), {
            preserveScroll: true,
            onSuccess: () => {
                restriction.clearErrors();
                if (
                    restriction.data.email.trim().toLowerCase() ===
                    row.email?.toLowerCase()
                ) {
                    restriction.reset();
                }
            },
            onError: (errors) =>
                setError(Object.values(errors)[0] || 'Không thể gỡ hạn chế.'),
        });
    }
    return (
        <main className="min-w-0 space-y-5 p-4 md:p-6">
            <Head title="Hạn chế voucher" />
            <h1 className="text-2xl font-semibold">Hạn chế voucher</h1>
            <p className="text-sm text-muted-foreground">
                Tài khoản đang bị hạn chế vẫn có thể đặt hàng khi bỏ mã giảm
                giá.
            </p>
            <nav className="flex gap-2" aria-label="Trạng thái rà soát">
                <Button asChild variant={history ? 'outline' : 'default'}>
                    <Link href={index()}>Đang hạn chế</Link>
                </Button>
                <Button asChild variant={history ? 'default' : 'outline'}>
                    <Link href={audits()}>Lịch sử gỡ hạn chế</Link>
                </Button>
            </nav>
            {!history && (
                <details className="rounded-lg border p-4">
                    <summary className="cursor-pointer font-medium">
                        Thêm hạn chế voucher
                    </summary>
                    <form
                        className="mt-4 grid max-w-xl gap-3"
                        onSubmit={(event) => {
                            event.preventDefault();
                            if (
                                restriction.processing ||
                                !window.confirm(
                                    'Hạn chế sử dụng voucher cho ' +
                                        restriction.data.email.trim() +
                                        '?',
                                )
                            )
                                return;
                            setError('');
                            restriction.post(store.url(), {
                                onSuccess: () => {
                                    restriction.reset();
                                    setTerm('');
                                },
                            });
                        }}
                    >
                        <label className="grid gap-1 text-sm">
                            Email khách hàng
                            <Input
                                type="email"
                                required
                                maxLength={255}
                                value={restriction.data.email}
                                onChange={(e) =>
                                    restriction.setData('email', e.target.value)
                                }
                            />
                        </label>
                        <label className="grid gap-1 text-sm">
                            Lý do hạn chế
                            <Input
                                required
                                maxLength={500}
                                value={restriction.data.reason}
                                onChange={(e) =>
                                    restriction.setData(
                                        'reason',
                                        e.target.value,
                                    )
                                }
                            />
                        </label>
                        {Object.entries(restriction.errors).map(
                            ([field, message]) => (
                                <p
                                    key={field}
                                    className="text-sm text-destructive"
                                    role="alert"
                                >
                                    {message}
                                </p>
                            ),
                        )}
                        <Button
                            className="w-fit"
                            disabled={
                                restriction.processing ||
                                !restriction.data.reason.trim()
                            }
                        >
                            {restriction.processing
                                ? 'Đang xử lý…'
                                : 'Hạn chế voucher'}
                        </Button>
                    </form>
                </details>
            )}
            <form
                className="flex max-w-lg gap-2"
                onSubmit={(event) => {
                    event.preventDefault();
                    setError('');
                    router.get(
                        (history ? audits : index).url(),
                        {
                            search: term,
                        },
                        {
                            onStart: () => setLoading(true),
                            onFinish: () => setLoading(false),
                            onError: () => setError('Không thể lọc danh sách.'),
                        },
                    );
                }}
            >
                <Input
                    aria-label="Tên hoặc email"
                    name="search"
                    value={term}
                    onChange={(e) => setTerm(e.target.value)}
                    maxLength={100}
                    placeholder="Tìm theo tên hoặc email"
                />
                <Button disabled={loading}>
                    {loading ? 'Đang tải…' : 'Tìm kiếm'}
                </Button>
            </form>
            {error && (
                <p role="alert" className="text-destructive">
                    {error}
                </p>
            )}
            {rows.data.length === 0 ? (
                <p className="rounded-lg border border-dashed p-8 text-center text-muted-foreground">
                    Không có bản ghi phù hợp.
                </p>
            ) : (
                <div className="overflow-auto rounded-lg border">
                    <table className="w-full text-left text-sm">
                        <thead className="bg-muted">
                            <tr className="[&>th]:p-3">
                                <th>Tài khoản</th>
                                <th>Lý do</th>
                                <th>Bắt đầu</th>
                                <th>{history ? 'Đã gỡ' : 'Thao tác'}</th>
                            </tr>
                        </thead>
                        <tbody className="divide-y">
                            {rows.data.map((row) => (
                                <tr key={row.id} className="[&>td]:p-3">
                                    <td>
                                        {row.name ??
                                            'Tài khoản #' + row.user_id}
                                        <div className="text-muted-foreground">
                                            {row.email}
                                        </div>
                                    </td>
                                    <td className="max-w-xs break-words">
                                        {row.reason || 'Chưa ghi lý do'}
                                    </td>
                                    <td>
                                        {row.restricted_at ?? 'Chưa ghi nhận'}
                                        {row.restricted_by && (
                                            <div>
                                                Admin #{row.restricted_by}
                                            </div>
                                        )}
                                    </td>
                                    <td>
                                        {history ? (
                                            <>
                                                {row.reviewed_at}
                                                <div>
                                                    Admin #{row.reviewed_by}
                                                </div>
                                            </>
                                        ) : (
                                            <Button
                                                variant="outline"
                                                disabled={form.processing}
                                                onClick={() => lift(row)}
                                            >
                                                {form.processing
                                                    ? 'Đang xử lý…'
                                                    : 'Gỡ hạn chế'}
                                            </Button>
                                        )}
                                    </td>
                                </tr>
                            ))}
                        </tbody>
                    </table>
                </div>
            )}
            <Pagination page={rows} />
        </main>
    );
}
