/**
 * Cấu hình giao diện xác thực (SCRUM-60).
 *
 * SOCIAL_LOGIN_ENABLED: đăng nhập Google thuộc SCRUM-30 (Optional), Apple chưa có ticket.
 * Khi còn `false`, dòng "Hoặc đăng nhập với" và các nút mạng xã hội KHÔNG được render
 * (không có nút giả bấm mà không làm gì). Khi backend OAuth sẵn sàng: bật cờ và khai báo
 * provider trong SOCIAL_PROVIDERS kèm URL chuyển hướng thật và file logo trong public/.
 */
export const SOCIAL_LOGIN_ENABLED = false;

export type SocialProvider = {
    id: 'google' | 'apple';
    label: string;
    /** URL backend bắt đầu luồng OAuth, ví dụ /auth/google/redirect. */
    href: string;
    /** Đường dẫn logo thương hiệu trong public/, ví dụ /images/brands/google.svg. */
    logoSrc: string;
};

export const SOCIAL_PROVIDERS: SocialProvider[] = [];

/** Khóa sessionStorage đánh dấu phiên vừa hết hạn (401/419) để trang đăng nhập hiện thông báo. */
export const SESSION_EXPIRED_KEY = 'kala:session-expired';
