import { Head } from '@inertiajs/react';
import { useState } from 'react';
import { CommerceShell, Pager, useCommerce } from '@/components/commerce';
import type { Page } from '@/components/commerce';
import { DailyCheckInCard } from '@/components/storefront/daily-check-in';
import type { DailyCheckInStatus } from '@/types/kala-check-in';

type Entry = {
    id: string;
    delta: number;
    balance_after: number;
    kind: string;
    source: string;
    reference: string;
    created_at: string;
};
type Balance = {
    balance: number;
    available: number;
    dailyCheckIn: DailyCheckInStatus;
    transactions: Page<Entry>;
};
const kinds: Record<string, string> = {
    DAILY_CHECK_IN: 'Thưởng điểm danh hằng ngày',
    ORDER_REWARD: 'Thưởng mua hàng',
    REVIEW_REWARD: 'Thưởng đánh giá',
    REDEEM: 'Đổi Xu giảm giá',
    REVERSE_REDEEM: 'Hoàn Xu đã dùng',
    REVERSE_ORDER_REWARD: 'Thu hồi thưởng mua hàng',
    REVERSE_REVIEW_REWARD: 'Thu hồi thưởng đánh giá',
};
export default function KalaPoints() {
    const [page, setPage] = useState(1);
    const { data, error, load, setData } = useCommerce<Balance>(
        `/api/customer/kala-xu?page=${page}`,
    );
    return (
        <>
            <Head title="Kala Xu" />
            <CommerceShell title="Kala Xu của bạn">
                {data?.dailyCheckIn && (
                    <DailyCheckInCard
                        state={data.dailyCheckIn}
                        onRefresh={load}
                        onClaimed={async (result) => {
                            setData((current) =>
                                current
                                    ? {
                                          ...current,
                                          balance: result.balance,
                                          available: Math.max(
                                              0,
                                              result.balance,
                                          ),
                                          dailyCheckIn: result.dailyCheckIn,
                                      }
                                    : current,
                            );
                            if (page !== 1) setPage(1);
                            else await load();
                        }}
                    />
                )}
                <div className="space-y-5 rounded-xl bg-white p-5">
                    <p className="text-3xl font-bold text-kala-blue">
                        {data?.balance ?? '…'} Xu
                    </p>
                    {data && data.balance < 0 && (
                        <p role="status" className="text-amber-800">
                            Xu thưởng đã được thu hồi khi hoàn đơn. Bạn cần tích
                            lũy bù số âm trước khi đổi Xu tiếp.
                        </p>
                    )}
                    <p className="text-sm">
                        Kala Xu là điểm khuyến mại, không chuyển nhượng, không
                        rút tiền và không liên quan ví Kala.
                    </p>
                    <p className="text-sm">
                        Mỗi 10.000đ thực trả tiền hàng của đơn hoàn tất nhận 1
                        Xu; đánh giá sau mua được duyệt nhận 10 Xu. Mỗi đơn/sản
                        phẩm chỉ nhận thưởng đánh giá một lần. 1 Xu đổi 100đ,
                        tối đa 20% tiền hàng sau voucher shop. Xu chưa có hạn sử
                        dụng.
                    </p>
                    <p className="text-sm">
                        Hủy/hoàn toàn bộ đơn con trả lại Xu đã dùng. Hoàn đơn
                        thu hồi thưởng mua hàng và thưởng đánh giá liên quan.
                    </p>
                    {error && <p role="alert">{error}</p>}
                    <h2 className="text-lg font-semibold">Lịch sử giao dịch</h2>
                    {data?.transactions.data.length === 0 && (
                        <p>Chưa có giao dịch Xu.</p>
                    )}
                    <div className="overflow-x-auto">
                        <table className="w-full text-left text-sm">
                            <thead>
                                <tr>
                                    <th className="p-2">Thời gian</th>
                                    <th className="p-2">
                                        Nội dung và tham chiếu
                                    </th>
                                    <th className="p-2">Thay đổi</th>
                                    <th className="p-2">Số dư sau</th>
                                </tr>
                            </thead>
                            <tbody>
                                {data?.transactions.data.map((entry) => (
                                    <tr key={entry.id} className="border-t">
                                        <td className="p-2 whitespace-nowrap">
                                            {new Date(
                                                entry.created_at.replace(
                                                    ' ',
                                                    'T',
                                                ) + 'Z',
                                            ).toLocaleString('vi-VN')}
                                        </td>
                                        <td className="max-w-sm p-2 break-words">
                                            {kinds[entry.kind] ?? entry.kind}
                                            <p className="text-xs text-kala-muted">
                                                {entry.reference}
                                            </p>
                                            <p className="text-xs break-all">
                                                {entry.id}
                                            </p>
                                        </td>
                                        <td className="p-2">
                                            {entry.delta > 0 ? '+' : ''}
                                            {entry.delta}
                                        </td>
                                        <td className="p-2">
                                            {entry.balance_after}
                                        </td>
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                    </div>
                    {data && (
                        <Pager
                            page={page}
                            last={data.transactions.last_page}
                            onPage={setPage}
                        />
                    )}
                </div>
            </CommerceShell>
        </>
    );
}
