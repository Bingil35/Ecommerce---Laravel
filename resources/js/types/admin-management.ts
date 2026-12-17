export const userStatuses = {
    ACTIVE: 'Đang hoạt động',
    INACTIVE: 'Không hoạt động',
    SUSPENDED: 'Tạm khóa',
    BANNED: 'Bị cấm',
};
export const shopStatuses = {
    PENDING: 'Chờ duyệt',
    ACTIVE: 'Đang hoạt động',
    REJECTED: 'Bị từ chối',
    PAUSED: 'Tạm nghỉ',
    SUSPENDED: 'Bị đình chỉ',
    CLOSED: 'Đã đóng',
};
export const roles = {
    CUSTOMER: 'Khách hàng',
    SHOP_OWNER: 'Chủ shop',
    ADMIN: 'Quản trị viên',
};
export type Filters = { search?: string; status?: string; role?: string };
export type ManagedUser = {
    id: number;
    name: string;
    email: string;
    status: keyof typeof userStatuses;
    roles: (keyof typeof roles)[];
    version: string;
    allowed_statuses: string[];
    created_at: string | null;
    last_login_at: string | null;
    email_verified_at: string | null;
};
export type ManagedShop = {
    id: string;
    shop_name: string;
    slug: string;
    status: keyof typeof shopStatuses;
    phone: string | null;
    email: string | null;
    address: string | null;
    address_province: string | null;
    address_ward: string | null;
    address_detail: string | null;
    logo_url: string | null;
    banner_url: string | null;
    review_note: string | null;
    owner: {
        id: number;
        name: string;
        email: string;
        status: keyof typeof userStatuses;
    } | null;
    version: string;
    allowed_statuses: string[];
    created_at: string | null;
};
