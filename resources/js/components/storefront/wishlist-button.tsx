/**
 * Nút tim "Yêu thích" dùng chung (SCRUM-88): bấm để thêm/bỏ sản phẩm khỏi danh sách yêu thích.
 *
 * - Cập nhật lạc quan rồi gọi PUT/DELETE /api/customer/wishlist/items/{productId}; lỗi thì hoàn nguyên
 *   và báo bằng toast. Đang gọi API thì khóa nút, không gửi trùng.
 * - Chưa đăng nhập thì chuyển tới trang đăng nhập. Sau khi đổi thành công, số trên icon tim ở header
 *   được tải lại.
 * - Tự chặn preventDefault/stopPropagation, nên đặt được bên trong card/link mà không mở link.
 *
 * Ví dụ:
 *
 *   // 1. Uncontrolled: component tự giữ trạng thái, bắt đầu từ initialActive.
 *   <WishlistButton productId={product.id} initialActive={false} />
 *
 *   // 2. Controlled: trang giữ trạng thái; onChange chỉ được gọi sau khi API thành công.
 *   <WishlistButton
 *       productId={product.id}
 *       active={saved.has(product.id)}
 *       onChange={(next) => toggleSaved(product.id, next)}
 *   />
 *
 * Trang hiện nhiều sản phẩm nên lấy trạng thái một lần cho cả danh sách bằng useWishlistStatuses(ids)
 * (lib/wishlist-status, gọi GET /api/customer/wishlist/status theo lô 50 id và dùng chung giữa các nút)
 * rồi truyền vào active, như ProductGrid. Nút tự ghi trạng thái mới vào kho dùng chung đó.
 * active={null} nghĩa là chưa biết (đang tải): nút bị khóa, không đoán là chưa yêu thích.
 */
import { router, usePage } from '@inertiajs/react';
import { Heart } from 'lucide-react';
import { useState } from 'react';
import type { MouseEvent } from 'react';
import { toast } from 'sonner';
import { errorMessage } from '@/lib/cart-api';
import { cn } from '@/lib/utils';
import {
    addToWishlist,
    refreshWishlistCount,
    removeFromWishlist,
} from '@/lib/wishlist-api';
import { setWishlistStatus } from '@/lib/wishlist-status';
import { login } from '@/routes';

type Size = 'sm' | 'md' | 'lg';

const BUTTON_SIZE: Record<Size, string> = {
    sm: 'size-7',
    md: 'size-8',
    lg: 'size-10',
};
const ICON_SIZE: Record<Size, string> = {
    sm: 'size-3.5',
    md: 'size-4',
    lg: 'size-5',
};

export type WishlistButtonProps = {
    productId: string;
    /**
     * Chế độ controlled. Không truyền thì component tự giữ trạng thái từ initialActive.
     * null: trạng thái chưa biết, nút bị khóa cho tới khi có giá trị.
     */
    active?: boolean | null;
    initialActive?: boolean;
    /** Gọi sau khi API thành công với trạng thái mới; lỗi thì không gọi. */
    onChange?: (nextActive: boolean) => void;
    /** overlay: nút tròn nền trắng đặt trên ảnh; inline: icon kèm chữ (label). */
    variant?: 'overlay' | 'inline';
    size?: Size;
    className?: string;
    /** Chữ hiển thị cạnh icon ở variant inline. */
    label?: string;
};

export function WishlistButton({
    productId,
    active,
    initialActive = false,
    onChange,
    variant = 'overlay',
    size = 'md',
    className,
    label,
}: WishlistButtonProps) {
    const { auth, wishlistCount } = usePage().props;
    const [ownActive, setOwnActive] = useState(initialActive);
    // Trạng thái lạc quan trong lúc chờ API; null là đang hiện đúng trạng thái thật.
    const [pending, setPending] = useState<boolean | null>(null);
    const unknown = pending === null && active === null;
    const current =
        pending ?? (active === undefined ? ownActive : active) ?? false;

    const toggle = async (event: MouseEvent<HTMLButtonElement>) => {
        event.preventDefault();
        event.stopPropagation();
        if (pending !== null || unknown) {
            return;
        }
        if (!auth.user) {
            router.visit(login.url());

            return;
        }
        // wishlistCount chỉ có với khách hàng đang hoạt động và đã xác minh email (như middleware của API).
        if (wishlistCount === null) {
            toast.error(
                'Chỉ tài khoản khách hàng đã xác minh email mới dùng được danh sách yêu thích.',
            );

            return;
        }

        const next = !current;
        setPending(next);
        try {
            await (next
                ? addToWishlist(productId)
                : removeFromWishlist(productId));
            if (active === undefined) {
                setOwnActive(next);
            }
            setWishlistStatus(productId, next);
            onChange?.(next);
            refreshWishlistCount();
        } catch (error) {
            toast.error(errorMessage(error));
        } finally {
            setPending(null);
        }
    };

    const actionLabel = unknown
        ? 'Đang tải trạng thái yêu thích'
        : current
          ? 'Bỏ khỏi yêu thích'
          : 'Thêm vào yêu thích';

    return (
        <button
            type="button"
            onClick={toggle}
            disabled={pending !== null || unknown}
            aria-busy={unknown || undefined}
            aria-pressed={unknown ? undefined : current}
            aria-label={variant === 'inline' && label ? undefined : actionLabel}
            title={actionLabel}
            className={cn(
                'group/wishlist inline-flex shrink-0 items-center justify-center outline-none focus-visible:ring-2 focus-visible:ring-kala-blue focus-visible:ring-offset-1 disabled:cursor-wait',
                unknown && 'opacity-60',
                variant === 'overlay'
                    ? cn(
                          'rounded-full bg-white shadow-sm hover:shadow-md',
                          BUTTON_SIZE[size],
                      )
                    : 'gap-1.5 rounded-full px-3 py-1.5 text-sm font-medium text-kala-navy hover:bg-kala-field',
                current
                    ? 'text-rose-500'
                    : 'text-kala-navy hover:text-rose-500',
                className,
            )}
        >
            <Heart
                aria-hidden
                fill={current ? 'currentColor' : 'none'}
                className={cn(
                    ICON_SIZE[size],
                    'transition-transform duration-200 group-active/wishlist:scale-90 motion-reduce:transition-none',
                    current &&
                        'animate-[wishlist-pop_250ms_ease-out] motion-reduce:animate-none',
                )}
            />
            {variant === 'inline' && label && <span>{label}</span>}
        </button>
    );
}
