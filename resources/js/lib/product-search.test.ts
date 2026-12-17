import { describe, expect, it } from 'vite-plus/test';
import {
    parseSearch,
    resetForErrors,
    searchParams,
    withQuery,
} from './product-search';

const PROVINCES = ['Hà Nội', 'TP. Hồ Chí Minh', 'Bình Dương'];

describe('parseSearch: tỉnh/thành trên URL', () => {
    it('đọc dạng shopProvince[] mà trang tự ghi lên URL', () => {
        const url = withQuery(
            '/search',
            searchParams({
                ...parseSearch('/search'),
                shopProvinces: PROVINCES,
            }),
        );

        expect(url).toContain('shopProvince%5B%5D=');
        expect(parseSearch(url).shopProvinces).toEqual(PROVINCES);
    });

    it('giữ nhiều tỉnh/thành khi tải lại (Laravel đổi URL thành shopProvince[0], [1], ...)', () => {
        // Đúng URL Inertia trả về sau khi tải lại: $request->fullUrl() của
        // /search?shopProvince[]=Hà Nội&shopProvince[]=TP. Hồ Chí Minh&shopProvince[]=Bình Dương
        const reloaded =
            '/search?shopProvince%5B0%5D=H%C3%A0%20N%E1%BB%99i' +
            '&shopProvince%5B1%5D=TP.%20H%E1%BB%93%20Ch%C3%AD%20Minh' +
            '&shopProvince%5B2%5D=B%C3%ACnh%20D%C6%B0%C6%A1ng&sort=price_asc';
        const state = parseSearch(reloaded);

        expect(state.shopProvinces).toEqual(PROVINCES);
        expect(state.sort).toBe('price_asc');
        // Ghi lại lên URL trang và URL API vẫn đủ các tỉnh/thành.
        expect(
            searchParams(state, { forApi: true }).getAll('shopProvince[]'),
        ).toEqual(PROVINCES);
    });

    it('đọc cả shopProvince=... của link cũ, bỏ trống và trùng', () => {
        const state = parseSearch(
            '/search?shopProvince=H%C3%A0%20N%E1%BB%99i&shopProvince[]=%20&shopProvince[3]=H%C3%A0%20N%E1%BB%99i&shopProvince[7]=Hu%E1%BA%BF',
        );

        expect(state.shopProvinces).toEqual(['Hà Nội', 'Huế']);
    });

    it('không nhận khóa gần giống', () => {
        const state = parseSearch(
            '/search?shopProvinces=A&shopProvince[x]=B&shopProvince[0][1]=C',
        );

        expect(state.shopProvinces).toEqual([]);
    });
});

describe('resetForErrors', () => {
    const state = {
        ...parseSearch('/search?brand=a'),
        shopProvinces: PROVINCES,
    };

    it('lỗi ở shopProvince.1 chỉ bỏ tỉnh/thành thứ hai', () => {
        expect(resetForErrors(state, ['shopProvince.1'])).toEqual({
            shopProvinces: ['Hà Nội', 'Bình Dương'],
        });
    });

    it('bỏ cùng lúc nhiều phần tử bị báo lỗi và các tham số khác', () => {
        expect(
            resetForErrors(state, [
                'shopProvince.0',
                'shopProvince.2',
                'brand',
            ]),
        ).toEqual({ shopProvinces: ['TP. Hồ Chí Minh'], brands: [] });
    });

    it('lỗi ở chính shopProvince bỏ cả nhóm', () => {
        expect(
            resetForErrors(state, ['shopProvince.1', 'shopProvince']),
        ).toEqual({ shopProvinces: [] });
        expect(resetForErrors(state, ['shopProvince'])).toEqual({
            shopProvinces: [],
        });
    });

    it('bỏ qua khóa lạ', () => {
        expect(resetForErrors(state, ['unknown'])).toEqual({});
    });
});
