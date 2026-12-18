import type { CheckedVoucher } from '@/types';

export type RecheckResult = {
    sent: CheckedVoucher;
    checked: CheckedVoucher | null;
    error: string | null;
};

/**
 * Gộp kết quả kiểm tra lại voucher vào lựa chọn hiện tại của khách.
 *
 * - Shop không còn trong giỏ: bỏ voucher của shop đó.
 * - Chỉ ghi kết quả cho mã vẫn đang được chọn; khách vừa chọn mã khác hoặc bỏ mã trong lúc chờ
 *   thì giữ nguyên lựa chọn mới hơn.
 * - Mã đang chọn mà không còn hợp lệ: bỏ và trả về để báo cho khách.
 */
export function mergeRechecked(
    current: Record<string, CheckedVoucher>,
    shops: Set<string>,
    results: RecheckResult[],
): { vouchers: Record<string, CheckedVoucher>; dropped: RecheckResult[] } {
    const vouchers: Record<string, CheckedVoucher> = {};
    for (const [shopId, voucher] of Object.entries(current)) {
        if (shops.has(shopId)) {
            vouchers[shopId] = voucher;
        }
    }

    const dropped: RecheckResult[] = [];
    for (const result of results) {
        const { sent, checked } = result;
        if (current[sent.shopId]?.code !== sent.code) {
            continue;
        }
        if (checked) {
            vouchers[sent.shopId] = checked;
        } else {
            delete vouchers[sent.shopId];
            dropped.push(result);
        }
    }

    return { vouchers, dropped };
}
