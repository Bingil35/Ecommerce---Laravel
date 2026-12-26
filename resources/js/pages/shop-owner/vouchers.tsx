import { Head, router } from '@inertiajs/react';
import { Plus, TicketPercent } from 'lucide-react';
import { useEffect, useState } from 'react';
import type { FormEvent } from 'react';
import InventoryPagination from '@/components/inventory/pagination';
import type { InventoryPage } from '@/components/inventory/pagination';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Dialog } from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import DisableVoucher from '@/components/vouchers/disable-voucher';
import { dateLabel, money, stateLabels } from '@/components/vouchers/types';
import type { Voucher } from '@/components/vouchers/types';
import VoucherForm from '@/components/vouchers/voucher-form';
import { useFlashToast } from '@/hooks/use-flash-toast';
import { index as platformIndex } from '@/routes/admin/coupons';
import { index } from '@/routes/shop-owner/coupons';

export default function Vouchers({
    coupons,
    filters,
    shop,
    canManage,
}: {
    coupons: InventoryPage<Voucher>;
    filters: { search: string; status: string };
    shop: { name: string; status: string } | null;
    canManage: boolean;
}) {
    useFlashToast();
    const title = shop ? 'Voucher của shop' : 'Voucher toàn sàn';
    const [search, setSearch] = useState(filters.search);
    const [status, setStatus] = useState(filters.status);
    const [editing, setEditing] = useState<{ coupon: Voucher | null } | null>(
        null,
    );
    const [disabling, setDisabling] = useState<Voucher | null>(null);
    const [loading, setLoading] = useState(false);
    const [error, setError] = useState('');

    useEffect(() => {
        const offHttp = router.on('httpException', (event) => {
            const code = event.detail.response.status;
            setError(
                code === 419
                    ? 'Phiên làm việc đã hết hạn. Vui lòng tải lại trang và đăng nhập lại.'
                    : code === 403
                      ? 'Bạn không có quyền thực hiện thao tác này hoặc tài khoản đã bị khóa.'
                      : code === 404
                        ? 'Không tìm thấy cửa hàng hoặc voucher. Vui lòng tải lại danh sách.'
                        : 'Không thể xử lý yêu cầu. Vui lòng thử lại sau.',
            );
            event.preventDefault();
        });
        const offNetwork = router.on('networkError', (event) => {
            setError(
                'Không thể kết nối máy chủ. Vui lòng kiểm tra kết nối và thử lại.',
            );
            event.preventDefault();
        });
        return () => {
            offHttp();
            offNetwork();
        };
    }, []);

    function filter(event: FormEvent) {
        event.preventDefault();
        setError('');
        router.get(
            shop ? index().url : platformIndex().url,
            { search, status },
            {
                preserveScroll: true,
                preserveState: false,
                onStart: () => setLoading(true),
                onFinish: () => setLoading(false),
                onError: () =>
                    setError(
                        'Bộ lọc không hợp lệ. Vui lòng kiểm tra từ khóa và trạng thái.',
                    ),
            },
        );
    }

    function closeDialog() {
        setError('');
        setEditing(null);
        setDisabling(null);
    }

    const feedback = error && (
        <div
            role="alert"
            className="rounded-lg border border-destructive p-4 text-sm text-destructive"
        >
            <p>{error}</p>
            <Button
                type="button"
                variant="outline"
                className="mt-2"
                onClick={() => window.location.reload()}
            >
                Tải lại trang
            </Button>
        </div>
    );

    return (
        <main className="flex min-w-0 flex-col gap-5 p-4 md:p-6">
            <Head title={title} />
            <header className="flex flex-wrap items-start justify-between gap-3">
                <div>
                    <h1 className="flex items-center gap-2 text-2xl font-semibold">
                        <TicketPercent aria-hidden="true" />
                        {title}
                    </h1>
                    <p className="mt-1 text-sm text-muted-foreground">
                        {shop
                            ? 'Quản lý ưu đãi của ' + shop.name + '.'
                            : 'Quản lý mã giảm giá, thời hạn và hạn mức sử dụng trên toàn sàn.'}
                    </p>
                </div>
                <Button
                    disabled={!canManage}
                    onClick={() => {
                        setError('');
                        setEditing({ coupon: null });
                    }}
                >
                    <Plus aria-hidden="true" />
                    Tạo voucher
                </Button>
            </header>
            {!canManage && (
                <p role="status" className="rounded-lg border p-4 text-sm">
                    Cửa hàng hiện chưa hoạt động. Bạn có thể xem danh sách; hãy
                    chờ cửa hàng hoạt động để thay đổi voucher.
                </p>
            )}
            {!editing && !disabling && feedback}
            <form
                onSubmit={filter}
                noValidate
                className="grid items-end gap-3 sm:grid-cols-[minmax(0,1fr)_auto_auto]"
                aria-busy={loading}
            >
                <div className="grid min-w-0 gap-2">
                    <Label htmlFor="voucher-search">Tìm mã voucher</Label>
                    <Input
                        id="voucher-search"
                        value={search}
                        maxLength={30}
                        onChange={(e) => setSearch(e.target.value)}
                        placeholder="Nhập mã cần tìm"
                    />
                </div>
                <div className="grid gap-2">
                    <Label htmlFor="voucher-filter">Trạng thái voucher</Label>
                    <select
                        id="voucher-filter"
                        className="h-9 rounded-md border bg-background px-3 text-sm"
                        value={status}
                        onChange={(e) => setStatus(e.target.value)}
                    >
                        <option value="">Tất cả trạng thái</option>
                        {Object.entries(stateLabels).map(([value, label]) => (
                            <option key={value} value={value}>
                                {label}
                            </option>
                        ))}
                    </select>
                </div>
                <Button type="submit" variant="outline" disabled={loading}>
                    {loading ? 'Đang tải…' : 'Lọc'}
                </Button>
            </form>
            <section
                aria-label="Danh sách voucher"
                aria-busy={loading}
                className="grid gap-4 lg:grid-cols-2"
            >
                {coupons.data.length === 0 && (
                    <p className="rounded-lg border p-6 text-sm text-muted-foreground lg:col-span-2">
                        {filters.search || filters.status
                            ? 'Không có voucher phù hợp với bộ lọc.'
                            : !shop
                              ? 'Chưa có voucher toàn sàn. Tạo ưu đãi đầu tiên để bắt đầu.'
                              : 'Cửa hàng chưa có voucher. Tạo ưu đãi đầu tiên để bắt đầu.'}
                    </p>
                )}
                {coupons.data.map((coupon) => (
                    <article
                        key={coupon.id}
                        className="flex min-w-0 flex-col gap-4 rounded-xl border p-4 sm:p-5"
                    >
                        <div className="flex flex-wrap items-center justify-between gap-2">
                            <h2 className="font-mono text-lg font-semibold break-all">
                                {coupon.code}
                            </h2>
                            <Badge
                                variant={
                                    coupon.state === 'ACTIVE'
                                        ? 'default'
                                        : 'secondary'
                                }
                            >
                                {stateLabels[coupon.state]}
                            </Badge>
                        </div>
                        <p className="text-2xl font-semibold">
                            Giảm{' '}
                            {coupon.discountType === 'PERCENTAGE'
                                ? `${coupon.discountValue}%`
                                : money(coupon.discountValue)}
                        </p>
                        <dl className="grid gap-2 text-sm">
                            <div>
                                <dt className="inline text-muted-foreground">
                                    Đơn tối thiểu:{' '}
                                </dt>
                                <dd className="inline">
                                    {money(coupon.minimumOrder ?? '0')}
                                </dd>
                            </div>
                            <div>
                                <dt className="inline text-muted-foreground">
                                    Giảm tối đa:{' '}
                                </dt>
                                <dd className="inline">
                                    {coupon.maximumDiscount
                                        ? money(coupon.maximumDiscount)
                                        : 'Không giới hạn'}
                                </dd>
                            </div>
                            <div>
                                <dt className="inline text-muted-foreground">
                                    Đã dùng:{' '}
                                </dt>
                                <dd className="inline">
                                    {coupon.usedCount} /{' '}
                                    {coupon.usageLimit ?? 'Không giới hạn'}
                                </dd>
                            </div>
                            <div>
                                <dt className="inline text-muted-foreground">
                                    Bắt đầu:{' '}
                                </dt>
                                <dd className="inline">
                                    {coupon.startAt
                                        ? dateLabel(coupon.startAt)
                                        : 'Có hiệu lực ngay'}
                                </dd>
                            </div>
                            <div>
                                <dt className="inline text-muted-foreground">
                                    Kết thúc:{' '}
                                </dt>
                                <dd className="inline">
                                    {dateLabel(coupon.endAt)}
                                </dd>
                            </div>
                        </dl>
                        <div className="mt-auto flex flex-wrap gap-2">
                            <Button
                                variant="outline"
                                disabled={!canManage}
                                aria-label={`Chỉnh sửa ${coupon.code}`}
                                onClick={() => {
                                    setError('');
                                    setEditing({ coupon });
                                }}
                            >
                                Chỉnh sửa
                            </Button>
                            <Button
                                variant="outline"
                                disabled={
                                    !canManage || coupon.status === 'INACTIVE'
                                }
                                aria-label={`Vô hiệu hóa ${coupon.code}`}
                                onClick={() => {
                                    setError('');
                                    setDisabling(coupon);
                                }}
                            >
                                Vô hiệu hóa
                            </Button>
                        </div>
                    </article>
                ))}
            </section>
            <InventoryPagination page={coupons} />
            <Dialog
                open={editing !== null}
                onOpenChange={(open) => {
                    if (!open) closeDialog();
                }}
            >
                {editing && (
                    <VoucherForm
                        key={editing.coupon?.id ?? 'new'}
                        coupon={editing.coupon}
                        platform={!shop}
                        feedback={feedback}
                        close={closeDialog}
                    />
                )}
            </Dialog>
            <Dialog
                open={disabling !== null}
                onOpenChange={(open) => {
                    if (!open) closeDialog();
                }}
            >
                {disabling && (
                    <DisableVoucher
                        key={disabling.id}
                        coupon={disabling}
                        platform={!shop}
                        feedback={feedback}
                        close={closeDialog}
                    />
                )}
            </Dialog>
        </main>
    );
}
