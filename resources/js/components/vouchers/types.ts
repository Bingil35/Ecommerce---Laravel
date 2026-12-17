export type Voucher = {
    id: string;
    code: string;
    discountType: 'PERCENTAGE' | 'FIXED_AMOUNT';
    discountValue: number;
    minimumOrder: string | null;
    maximumDiscount: string | null;
    usageLimit: number | null;
    usedCount: number;
    startAt: string | null;
    endAt: string | null;
    status: 'ACTIVE' | 'INACTIVE';
    state: 'ACTIVE' | 'INACTIVE' | 'SCHEDULED' | 'EXPIRED' | 'EXHAUSTED';
    revision: number;
};

export const stateLabels = {
    ACTIVE: 'Đang áp dụng',
    INACTIVE: 'Đã vô hiệu hóa',
    SCHEDULED: 'Chưa bắt đầu',
    EXPIRED: 'Đã hết hạn',
    EXHAUSTED: 'Đã hết lượt',
};

export function money(amount: string | number) {
    return new Intl.NumberFormat('vi-VN', {
        style: 'currency',
        currency: 'VND',
        maximumFractionDigits: 2,
    }).format(Number(amount));
}

export function dateLabel(value: string | null) {
    return value ? new Date(value).toLocaleString('vi-VN') : 'Không giới hạn';
}
