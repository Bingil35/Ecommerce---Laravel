import { usePage } from '@inertiajs/react';
import { useEffect, useSyncExternalStore } from 'react';
import { getWishlistStatus } from '@/lib/wishlist-api';

/**
 * Trạng thái yêu thích dùng chung cho mọi nút tim trên các trang (SCRUM-88): cùng một sản phẩm hiện ở
 * nhiều chỗ (nổi bật + mới, chi tiết + liên quan) luôn cùng trạng thái. Lưu theo tài khoản đang đăng nhập,
 * đổi tài khoản thì bỏ hết. Chỉ là hiển thị: thêm/bỏ thật vẫn do API quyết định.
 */
const MAX_IDS_PER_REQUEST = 50;

let owner: number | string | null = null;
const statuses = new Map<string, boolean>();
const loading = new Set<string>();
const listeners = new Set<() => void>();
// Bản chụp bất biến, tạo mới mỗi lần đổi: component đọc trạng thái qua giá trị này nên React (và React
// Compiler, vốn ghi nhớ hàm không có phụ thuộc) luôn thấy thay đổi và vẽ lại.
let snapshot: ReadonlyMap<string, boolean> = new Map();

function emit(): void {
    snapshot = new Map(statuses);
    listeners.forEach((listener) => listener());
}

function getSnapshot(): ReadonlyMap<string, boolean> {
    return snapshot;
}

function subscribe(listener: () => void): () => void {
    listeners.add(listener);

    return () => listeners.delete(listener);
}

/** Ghi trạng thái sau khi thêm/bỏ thành công (WishlistButton gọi). */
export function setWishlistStatus(productId: string, active: boolean): void {
    statuses.set(productId.toLowerCase(), active);
    emit();
}

/** Sau "Xóa tất cả": mọi sản phẩm đã biết đều không còn yêu thích. */
export function clearWishlistStatuses(): void {
    for (const id of statuses.keys()) {
        statuses.set(id, false);
    }
    emit();
}

/**
 * Trạng thái của các sản phẩm đang hiện. Với khách hàng, id chưa biết được hỏi một lần qua
 * GET /api/customer/wishlist/status (tối đa 50 id mỗi lần); lỗi thì coi như chưa yêu thích.
 * Khách vãng lai và vai trò khác không gọi API.
 */
export function useWishlistStatuses(
    productIds: string[],
): (productId: string) => boolean {
    const { auth, wishlistCount } = usePage().props;
    const userId = (auth.user as typeof auth.user | null)?.id ?? null;
    const customer = wishlistCount !== null && userId !== null;
    const current = useSyncExternalStore(subscribe, getSnapshot);

    const missingKey = productIds
        .map((id) => id.toLowerCase())
        .filter((id) => !statuses.has(id) && !loading.has(id))
        .join(',');

    useEffect(() => {
        if (owner !== userId) {
            owner = userId;
            statuses.clear();
            loading.clear();
            emit();
        }
        if (!customer || missingKey === '') {
            return;
        }
        const ids = missingKey
            .split(',')
            .filter((id) => !statuses.has(id) && !loading.has(id));
        for (let i = 0; i < ids.length; i += MAX_IDS_PER_REQUEST) {
            const chunk = ids.slice(i, i + MAX_IDS_PER_REQUEST);
            chunk.forEach((id) => loading.add(id));
            // Kết quả về sau khi đã đổi tài khoản thì bỏ, không ghi vào trạng thái của người khác.
            const save = (value: (id: string) => boolean) => {
                if (owner === userId) {
                    chunk.forEach((id) => statuses.set(id, value(id)));
                }
            };
            getWishlistStatus(chunk)
                .then(
                    (result) => save((id) => result[id] === true),
                    () => save(() => false),
                )
                .finally(() => {
                    chunk.forEach((id) => loading.delete(id));
                    if (owner === userId) {
                        emit();
                    }
                });
        }
    }, [customer, missingKey, userId]);

    return (productId: string) => current.get(productId.toLowerCase()) ?? false;
}
