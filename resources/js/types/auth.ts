/** Khớp App\Models\User::STATUS_*; chỉ ACTIVE mới tạo được phiên đăng nhập. */
export type UserStatus = 'ACTIVE' | 'INACTIVE' | 'SUSPENDED' | 'BANNED';

/** Vai trò do HandleInertiaRequests chia sẻ trong auth.roles (chỉ để hiển thị, quyền thật ở backend). */
export type RoleName = 'CUSTOMER' | 'SHOP_OWNER' | 'ADMIN';

export type User = {
    id: number;
    name: string;
    email: string;
    avatar?: string | null;
    avatar_url?: string | null;
    email_verified_at: string | null;
    created_at: string;
    updated_at: string;
    status: UserStatus;
    [key: string]: unknown;
};

export type Auth = {
    // Thực tế backend gửi null khi chưa đăng nhập; giữ kiểu cũ để không đụng các trang
    // settings (SCRUM-62). Trang công khai nên kiểm tra `auth.user` trước khi dùng.
    user: User;
    roles: RoleName[];
};
