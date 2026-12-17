const currency = new Intl.NumberFormat('vi-VN', { maximumFractionDigits: 0 });

/** 3602 -> "3.602" */
export function formatNumber(value: number): string {
    return currency.format(value);
}

/** "500000.00" -> "500.000₫" */
export function formatPrice(value: string | number): string {
    return `${currency.format(Number(value))}₫`;
}

/** Phần trăm giảm đã làm tròn, null khi không có giá gốc lớn hơn giá bán. */
export function discountPercent(
    price: string,
    comparePrice: string | null,
): number | null {
    const sale = Number(price);
    const original = Number(comparePrice);
    if (!comparePrice || !(original > sale)) {
        return null;
    }

    return Math.round(((original - sale) / original) * 100);
}
