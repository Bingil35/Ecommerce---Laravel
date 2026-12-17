import type { PublicProductVariant } from '@/types';

/** Giá trị đang chọn của từng thuộc tính, cùng thứ tự với options (rỗng khi chưa chọn). */
export type Selection = string[];

export type ValueState = 'available' | 'sold-out' | 'unavailable';

const sameValues = (variant: PublicProductVariant, selection: Selection) =>
    variant.values.length === selection.length &&
    variant.values.every((value, index) => value === selection[index]);

export function findVariant(
    variants: PublicProductVariant[],
    selection: Selection,
): PublicProductVariant | undefined {
    return variants.find((variant) => sameValues(variant, selection));
}

/**
 * Lựa chọn ban đầu: biến thể rẻ nhất còn hàng, hết hàng hết thì biến thể rẻ nhất
 * (API đã sắp biến thể theo giá tăng dần).
 */
export function initialSelection(variants: PublicProductVariant[]): Selection {
    const variant =
        variants.find((item) => item.availableStock > 0) ?? variants[0];

    return variant ? [...variant.values] : [];
}

/**
 * Chọn một giá trị. Nếu tổ hợp mới không có biến thể nào, chuyển sang biến thể có giá trị đó
 * giữ được nhiều lựa chọn cũ nhất (ưu tiên còn hàng), để lựa chọn luôn ứng với một biến thể thật.
 */
export function selectValue(
    variants: PublicProductVariant[],
    selection: Selection,
    option: number,
    value: string,
): Selection {
    const wanted = selection.map((current, index) =>
        index === option ? value : current,
    );

    if (findVariant(variants, wanted)) {
        return wanted;
    }

    const score = (variant: PublicProductVariant) =>
        variant.values.filter((item, index) => item === selection[index])
            .length *
            2 +
        (variant.availableStock > 0 ? 1 : 0);
    const best = variants
        .filter((variant) => variant.values[option] === value)
        .reduce<PublicProductVariant | undefined>(
            (current, variant) =>
                current === undefined || score(variant) > score(current)
                    ? variant
                    : current,
            undefined,
        );

    return best ? [...best.values] : wanted;
}

/**
 * Trạng thái của một giá trị khi giữ nguyên các lựa chọn khác: có hàng, hết hàng,
 * hoặc không có tổ hợp (bấm vào sẽ đổi các lựa chọn khác theo selectValue).
 */
export function valueState(
    variants: PublicProductVariant[],
    selection: Selection,
    option: number,
    value: string,
): ValueState {
    const variant = findVariant(
        variants,
        selection.map((current, index) => (index === option ? value : current)),
    );

    if (!variant) {
        return 'unavailable';
    }

    return variant.availableStock > 0 ? 'available' : 'sold-out';
}
