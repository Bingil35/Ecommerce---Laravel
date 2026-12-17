import { router } from '@inertiajs/react';
import type { Shop, ShopFormData, ShopStatus } from '@/types';

/** Áp dụng các trường vừa lưu lên dữ liệu mới nhất của trang. */
export function updateShopProp(shopId: string, changes: Partial<Shop>): void {
    router.flushAll();
    router.replaceProp<{ shop?: Shop | null }>(
        'shop',
        (_: unknown, { shop }: { shop?: Shop | null }) =>
            shop?.id === shopId ? { ...shop, ...changes } : shop,
    );
}

/** Thứ tự trường trên form, dùng để đưa focus vào lỗi đầu tiên. */
export const SHOP_FIELD_ORDER = [
    'shopName',
    'phone',
    'email',
    'addressProvince',
    'addressWard',
    'addressDetail',
] as const;

export const SHOP_STATUS_LABELS: Record<ShopStatus, string> = {
    PENDING: 'Chờ duyệt',
    ACTIVE: 'Đang hoạt động',
    REJECTED: 'Bị từ chối',
    PAUSED: 'Tạm nghỉ',
    SUSPENDED: 'Bị đình chỉ',
    CLOSED: 'Đã đóng',
};

export function shopFormData(shop: Shop | null): ShopFormData {
    return {
        shopName: shop?.shopName ?? '',
        phone: shop?.phone ?? '',
        email: shop?.email ?? '',
        // Địa chỉ ghép do backend tạo từ ba ô bên dưới. Chỉ gửi lại địa chỉ dạng tự do (cửa hàng
        // chưa khai tỉnh/xã) để lưu hồ sơ không làm mất nó.
        address: hasStructuredAddress(shop) ? '' : (shop?.address ?? ''),
        addressProvince: shop?.addressProvince ?? '',
        addressWard: shop?.addressWard ?? '',
        addressDetail: shop?.addressDetail ?? '',
    };
}

function hasStructuredAddress(shop: Shop | null): boolean {
    return Boolean(
        shop?.addressProvince || shop?.addressWard || shop?.addressDetail,
    );
}
