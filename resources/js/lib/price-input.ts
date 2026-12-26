/** Số chữ số tối đa trước dấu thập phân: khớp MAX_PRICE (9999999999999999) của API danh sách yêu thích. */
export const MAX_PRICE_INTEGER_DIGITS = 16;
/** Số chữ số tối đa sau dấu thập phân mà bộ lọc gửi đi. */
export const MAX_PRICE_FRACTION_DIGITS = 16;

/**
 * Chuẩn hóa giá người dùng nhập về dạng thập phân thường mà URL và API dùng, giữ chính xác giá trị:
 * '199500' giữ nguyên, '1e5' thành '100000', '1.5E5' thành '150000', '25e-1' thành '2.5'; chuỗi rỗng là
 * không lọc. Chuyển bằng cách dời dấu thập phân trên chuỗi chữ số, không qua Number(), nên không làm
 * tròn: '1e-999' không bị biến thành 0.
 *
 * Trả về null khi không phải số không âm dạng thập phân (có thể kèm số mũ), hoặc khi giá trị chính xác
 * cần quá MAX_PRICE_INTEGER_DIGITS chữ số nguyên hay MAX_PRICE_FRACTION_DIGITS chữ số thập phân. Nơi gọi
 * báo lỗi và không áp dụng bộ lọc.
 */
export function normalizePrice(input: string): string | null {
    const value = input.trim();
    if (value === '') {
        return '';
    }
    const match = /^(\d*)(?:\.(\d*))?(?:e([+-]?\d+))?$/i.exec(value);
    if (match === null) {
        return null;
    }
    const integer = match[1];
    const fraction = match[2] ?? '';
    if (integer === '' && fraction === '') {
        return null;
    }

    // Giá trị = 0.<digits> × 10^point. Số mũ quá dài thành ±Infinity và bị loại ở bước kiểm tra phạm vi.
    let digits = integer + fraction;
    let point = integer.length + Number(match[3] ?? '0');
    const leadingZeros = /^0*/.exec(digits)![0].length;
    digits = digits.slice(leadingZeros).replace(/0+$/, '');
    point -= leadingZeros;
    if (digits === '') {
        return '0';
    }

    const integerDigits = Math.max(point, 0);
    const fractionDigits = Math.max(digits.length - point, 0);
    if (
        integerDigits > MAX_PRICE_INTEGER_DIGITS ||
        fractionDigits > MAX_PRICE_FRACTION_DIGITS
    ) {
        return null;
    }

    if (point <= 0) {
        return `0.${'0'.repeat(-point)}${digits}`;
    }
    if (point >= digits.length) {
        return digits + '0'.repeat(point - digits.length);
    }

    return `${digits.slice(0, point)}.${digits.slice(point)}`;
}

/**
 * So sánh chính xác hai giá đã qua normalizePrice (không rỗng): âm khi a < b, 0 khi bằng, dương khi
 * a > b. Không dùng Number() vì giá 16 chữ số kèm phần thập phân vượt độ chính xác của số thực.
 */
export function comparePrices(a: string, b: string): number {
    const [aInteger, aFraction = ''] = a.split('.');
    const [bInteger, bFraction = ''] = b.split('.');
    if (aInteger.length !== bInteger.length) {
        return aInteger.length - bInteger.length;
    }
    const width = Math.max(aFraction.length, bFraction.length);
    const left = aInteger + aFraction.padEnd(width, '0');
    const right = bInteger + bFraction.padEnd(width, '0');

    return left === right ? 0 : left < right ? -1 : 1;
}
