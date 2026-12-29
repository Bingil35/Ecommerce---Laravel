import { describe, expect, it } from 'vite-plus/test';
import {
    MAX_CHECKOUT_ITEMS,
    selectedLines,
    toggleAll,
    toggleLine,
} from './cart-selection';

const lines = (count: number) =>
    Array.from({ length: count }, (_, index) => `line-${index + 1}`);

describe('selectedLines', () => {
    it('mặc định chọn mọi dòng mua được khi giỏ không quá 200 dòng', () => {
        expect(selectedLines(['a', 'b', 'c'], null)).toEqual(['a', 'b', 'c']);
    });

    it('giỏ trên 200 dòng: mặc định chọn 200 dòng đầu, các dòng còn lại để lần sau', () => {
        const all = lines(201);

        const selected = selectedLines(all, null);

        expect(selected).toHaveLength(MAX_CHECKOUT_ITEMS);
        expect(selected.at(-1)).toBe('line-200');
        expect(selected).not.toContain('line-201');
    });

    it('giữ lựa chọn của khách theo thứ tự trong giỏ và bỏ dòng không còn mua được', () => {
        expect(selectedLines(['a', 'b', 'c'], ['c', 'gone', 'a'])).toEqual([
            'a',
            'c',
        ]);
    });
});

describe('toggleLine', () => {
    it('chọn và bỏ chọn một dòng', () => {
        expect(toggleLine(['a'], 'b')).toEqual(['a', 'b']);
        expect(toggleLine(['a', 'b'], 'a')).toEqual(['b']);
    });

    it('không chọn quá 200 dòng nhưng vẫn bỏ chọn được', () => {
        const full = lines(200);

        expect(toggleLine(full, 'line-201')).toBe(full);
        expect(toggleLine(full, 'line-1')).toHaveLength(199);
    });
});

describe('toggleAll', () => {
    it('chọn tất cả rồi bỏ chọn tất cả', () => {
        expect(toggleAll(['a', 'b'], ['a'])).toEqual(['a', 'b']);
        expect(toggleAll(['a', 'b'], ['a', 'b'])).toEqual([]);
    });

    it('giỏ trên 200 dòng: chọn tất cả chỉ lấy 200 dòng đầu', () => {
        const all = lines(250);

        expect(toggleAll(all, [])).toEqual(all.slice(0, 200));
        expect(toggleAll(all, all.slice(50, 250))).toEqual([]);
    });
});
