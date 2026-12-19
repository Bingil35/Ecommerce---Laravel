import { describe, expect, it } from 'vite-plus/test';
import type { PublicProductVariant } from '@/types';
import {
    findVariant,
    initialSelection,
    selectValue,
    valueState,
} from './product-variants';

function variant(
    sku: string,
    values: string[],
    availableStock: number,
    price = '100.00',
): PublicProductVariant {
    return {
        id: sku,
        sku,
        price,
        comparePrice: null,
        availableStock,
        values,
        mediaId: null,
    };
}

// Đã sắp theo giá tăng dần như API trả về. Không có tổ hợp Xanh-S.
const VARIANTS = [
    variant('DO-S', ['Đỏ', 'S'], 0, '100.00'),
    variant('DO-M', ['Đỏ', 'M'], 4, '110.00'),
    variant('XANH-M', ['Xanh', 'M'], 2, '120.00'),
    variant('XANH-L', ['Xanh', 'L'], 0, '130.00'),
];

describe('initialSelection', () => {
    it('chọn biến thể rẻ nhất còn hàng', () => {
        expect(initialSelection(VARIANTS)).toEqual(['Đỏ', 'M']);
    });

    it('hết hàng toàn bộ thì vẫn chọn biến thể rẻ nhất', () => {
        expect(
            initialSelection(
                VARIANTS.map((item) => ({ ...item, availableStock: 0 })),
            ),
        ).toEqual(['Đỏ', 'S']);
    });

    it('sản phẩm không có thuộc tính: một biến thể, lựa chọn rỗng', () => {
        const single = [variant('SP', [], 3)];

        expect(initialSelection(single)).toEqual([]);
        expect(findVariant(single, [])?.sku).toBe('SP');
    });
});

describe('selectValue', () => {
    it('giữ lựa chọn khác khi tổ hợp mới tồn tại', () => {
        expect(selectValue(VARIANTS, ['Đỏ', 'M'], 0, 'Xanh')).toEqual([
            'Xanh',
            'M',
        ]);
    });

    it('tổ hợp không tồn tại thì chuyển sang biến thể gần nhất, ưu tiên còn hàng', () => {
        // Xanh-S không có: Xanh-M (còn hàng) thắng Xanh-L (hết hàng).
        expect(selectValue(VARIANTS, ['Đỏ', 'S'], 0, 'Xanh')).toEqual([
            'Xanh',
            'M',
        ]);
        // L chỉ có với Xanh.
        expect(selectValue(VARIANTS, ['Đỏ', 'M'], 1, 'L')).toEqual([
            'Xanh',
            'L',
        ]);
    });

    it('lựa chọn luôn ứng với một biến thể có thật', () => {
        for (const start of VARIANTS) {
            for (const [option, value] of [
                [0, 'Đỏ'],
                [0, 'Xanh'],
                [1, 'S'],
                [1, 'M'],
                [1, 'L'],
            ] as const) {
                expect(
                    findVariant(
                        VARIANTS,
                        selectValue(VARIANTS, start.values, option, value),
                    ),
                ).toBeDefined();
            }
        }
    });
});

describe('valueState', () => {
    it('phân biệt còn hàng, hết hàng và không có tổ hợp', () => {
        const selection = ['Đỏ', 'M'];

        expect(valueState(VARIANTS, selection, 1, 'M')).toBe('available');
        expect(valueState(VARIANTS, selection, 1, 'S')).toBe('sold-out');
        expect(valueState(VARIANTS, selection, 1, 'L')).toBe('unavailable');
        expect(valueState(VARIANTS, selection, 0, 'Xanh')).toBe('available');
    });
});
