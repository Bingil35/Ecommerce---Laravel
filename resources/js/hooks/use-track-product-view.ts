import { usePage } from '@inertiajs/react';
import { useEffect, useRef } from 'react';
import { recordProductView } from '@/lib/recently-viewed-api';

/**
 * Ghi nhận lượt xem sản phẩm vào lịch sử "Sản phẩm đã xem" (POST /api/customer/recently-viewed),
 * một lần cho mỗi lần mở trang chi tiết. Chỉ gọi với khách hàng đang hoạt động và đã xác minh email
 * (khi đó mới có wishlistCount, cùng điều kiện với middleware của API); lỗi thì bỏ qua, không làm
 * phiền người đang xem sản phẩm.
 */
export function useTrackProductView(productId: string): void {
    const { wishlistCount } = usePage().props;
    const eligible = wishlistCount !== null;
    // Giữ id đã ghi để StrictMode (chạy effect hai lần ở môi trường dev) không gửi trùng.
    const recorded = useRef<string | null>(null);

    useEffect(() => {
        if (!eligible || recorded.current === productId) {
            return;
        }
        recorded.current = productId;
        recordProductView(productId).catch(() => {
            // Ghi lịch sử là phụ: không báo lỗi, lần xem sau sẽ ghi lại.
        });
    }, [eligible, productId]);
}
