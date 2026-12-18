import { describe, expect, it } from 'vite-plus/test';
import type { CheckedVoucher } from '@/types';
import { mergeRechecked } from './cart-vouchers';

function voucher(
    shopId: string,
    code: string,
    discountAmount = '10000.00',
): CheckedVoucher {
    return {
        couponId: `${shopId}-${code}`,
        code,
        shopId,
        subtotal: '100000.00',
        discountAmount,
        total: '90000.00',
    };
}

describe('mergeRechecked', () => {
    it('cập nhật số tiền giảm cho mã vẫn đang chọn', () => {
        const current = { a: voucher('a', 'GIAM10') };

        const { vouchers, dropped } = mergeRechecked(current, new Set(['a']), [
            {
                sent: current.a,
                checked: voucher('a', 'GIAM10', '20000.00'),
                error: null,
            },
        ]);

        expect(vouchers.a.discountAmount).toBe('20000.00');
        expect(dropped).toEqual([]);
    });

    it('giữ mã khách vừa chọn trong lúc đang kiểm tra lại', () => {
        const old = voucher('a', 'CU');
        // Lúc gửi kiểm tra là mã CU; trong lúc chờ khách đã đổi sang MOI và thêm voucher shop b.
        const current = { a: voucher('a', 'MOI'), b: voucher('b', 'SHOPB') };

        const { vouchers, dropped } = mergeRechecked(
            current,
            new Set(['a', 'b']),
            [{ sent: old, checked: null, error: 'Hết hạn' }],
        );

        expect(vouchers).toEqual(current);
        expect(dropped).toEqual([]);
    });

    it('không thêm lại mã khách đã bỏ trong lúc chờ', () => {
        const old = voucher('a', 'GIAM10');

        const { vouchers } = mergeRechecked({}, new Set(['a']), [
            { sent: old, checked: old, error: null },
        ]);

        expect(vouchers).toEqual({});
    });

    it('bỏ mã không còn hợp lệ và voucher của shop không còn trong giỏ', () => {
        const current = {
            a: voucher('a', 'DON500K'),
            gone: voucher('gone', 'X'),
        };

        const { vouchers, dropped } = mergeRechecked(current, new Set(['a']), [
            { sent: current.a, checked: null, error: 'Mua thêm 1₫' },
        ]);

        expect(vouchers).toEqual({});
        expect(dropped.map((result) => result.sent.code)).toEqual(['DON500K']);
    });
});
