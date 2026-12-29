/** Số dòng tối đa mỗi lần đặt hàng, khớp CheckoutRequest::MAX_ITEMS. */
export const MAX_CHECKOUT_ITEMS = 200;

/**
 * Các dòng đang chọn để đặt hàng, theo thứ tự trong giỏ.
 *
 * `picked === null` nghĩa là khách chưa tự chọn: mặc định chọn các dòng mua được đầu tiên, tối đa `max` dòng.
 * Dòng đã bị xóa hoặc không còn mua được tự rời khỏi lựa chọn.
 */
export function selectedLines(
    purchasable: string[],
    picked: string[] | null,
    max = MAX_CHECKOUT_ITEMS,
): string[] {
    if (picked === null) {
        return purchasable.slice(0, max);
    }

    const chosen = new Set(picked);

    return purchasable.filter((id) => chosen.has(id)).slice(0, max);
}

/** Chọn hoặc bỏ chọn một dòng; đã đủ `max` dòng thì không chọn thêm. */
export function toggleLine(
    selected: string[],
    id: string,
    max = MAX_CHECKOUT_ITEMS,
): string[] {
    if (selected.includes(id)) {
        return selected.filter((current) => current !== id);
    }

    return selected.length >= max ? selected : [...selected, id];
}

/** Chọn tất cả (tối đa `max` dòng đầu); nếu đã chọn đủ thì bỏ chọn tất cả. */
export function toggleAll(
    purchasable: string[],
    selected: string[],
    max = MAX_CHECKOUT_ITEMS,
): string[] {
    const full = Math.min(purchasable.length, max);

    return full > 0 && selected.length >= full ? [] : purchasable.slice(0, max);
}
