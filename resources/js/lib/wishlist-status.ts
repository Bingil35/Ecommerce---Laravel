import { router, usePage } from '@inertiajs/react';
import { useEffect, useSyncExternalStore } from 'react';
import { getWishlistStatus } from '@/lib/wishlist-api';

/**
 * Trạng thái yêu thích dùng chung cho mọi nút tim trên các trang (SCRUM-88): cùng một sản phẩm hiện ở
 * nhiều chỗ (nổi bật + mới, chi tiết + liên quan) luôn cùng trạng thái. Lưu theo tài khoản đang đăng nhập,
 * đổi tài khoản thì bỏ hết. Chỉ là hiển thị: thêm/bỏ thật vẫn do API quyết định.
 *
 * Chưa biết (đang hỏi API, hoặc hỏi lỗi) khác với false: nút tim khóa lại thay vì hiện tim rỗng, để lần
 * bấm đầu không gửi lệnh thêm cho một sản phẩm đã lưu.
 */
const MAX_IDS_PER_REQUEST = 50;

let owner: number | string | null = null;
// Tăng mỗi khi đổi tài khoản: phản hồi của lượt trước bị bỏ.
let epoch = 0;
const statuses = new Map<string, boolean>();
const loading = new Set<string>();
// Hỏi lỗi: không hỏi lại ngay (tránh vòng lặp request), chỉ hỏi lại ở lần chuyển trang sau.
const failed = new Set<string>();
// Thứ tự các lần ghi: một phản hồi GET chỉ được ghi đè id chưa bị thêm/bỏ/xóa tất cả kể từ lúc gửi.
let sequence = 0;
const writtenAt = new Map<string, number>();
let clearedAt = 0;
const listeners = new Set<() => void>();
// Bản chụp bất biến, tạo mới mỗi lần đổi: component đọc trạng thái qua giá trị này nên React (và React
// Compiler, vốn ghi nhớ hàm không có phụ thuộc) luôn thấy thay đổi và vẽ lại.
let snapshot: ReadonlyMap<string, boolean> = new Map();
// Trên máy chủ (SSR) và lúc hydrate: chưa biết gì.
const SERVER_SNAPSHOT: ReadonlyMap<string, boolean> = new Map();
let navigationHooked = false;

function emit(): void {
    snapshot = new Map(statuses);
    listeners.forEach((listener) => listener());
}

function getSnapshot(): ReadonlyMap<string, boolean> {
    return snapshot;
}

function getServerSnapshot(): ReadonlyMap<string, boolean> {
    return SERVER_SNAPSHOT;
}

function subscribe(listener: () => void): () => void {
    listeners.add(listener);

    return () => listeners.delete(listener);
}

/** Ghi trạng thái sau khi thêm/bỏ thành công (WishlistButton gọi). */
export function setWishlistStatus(productId: string, active: boolean): void {
    const id = productId.toLowerCase();
    statuses.set(id, active);
    writtenAt.set(id, ++sequence);
    failed.delete(id);
    emit();
}

/** Sau "Xóa tất cả": mọi sản phẩm đều không còn yêu thích, kể cả id đang chờ phản hồi GET. */
export function clearWishlistStatuses(): void {
    clearedAt = ++sequence;
    for (const id of statuses.keys()) {
        statuses.set(id, false);
    }
    for (const id of [...loading, ...failed]) {
        statuses.set(id, false);
    }
    failed.clear();
    emit();
}

/**
 * Trạng thái của các sản phẩm đang hiện: true/false, hoặc null khi chưa biết (đang tải hay tải lỗi).
 * Với khách hàng, id chưa biết được hỏi một lần qua GET /api/customer/wishlist/status (tối đa 50 id
 * mỗi lần). Khách vãng lai và vai trò khác không có danh sách yêu thích nên luôn là false, không gọi API.
 */
export function useWishlistStatuses(
    productIds: string[],
): (productId: string) => boolean | null {
    const { auth, wishlistCount } = usePage().props;
    const userId = (auth.user as typeof auth.user | null)?.id ?? null;
    const customer = wishlistCount !== null && userId !== null;
    const current = useSyncExternalStore(
        subscribe,
        getSnapshot,
        getServerSnapshot,
    );
    // Lần render đầu trên trình duyệt có thể đọc kho của tài khoản trước (effect chưa kịp xóa).
    const sameOwner = owner === userId;

    const missingKey = productIds
        .map((id) => id.toLowerCase())
        .filter(
            (id) =>
                !sameOwner ||
                (!statuses.has(id) && !loading.has(id) && !failed.has(id)),
        )
        .join(',');

    useEffect(() => {
        if (!navigationHooked) {
            navigationHooked = true;
            router.on('navigate', () => {
                if (failed.size > 0) {
                    failed.clear();
                    emit();
                }
            });
        }
        if (owner !== userId) {
            owner = userId;
            epoch++;
            statuses.clear();
            loading.clear();
            failed.clear();
            writtenAt.clear();
            clearedAt = 0;
            emit();
        }
        if (!customer || missingKey === '') {
            return;
        }
        const ids = missingKey
            .split(',')
            .filter(
                (id) =>
                    !statuses.has(id) && !loading.has(id) && !failed.has(id),
            );
        const requestEpoch = epoch;
        for (let i = 0; i < ids.length; i += MAX_IDS_PER_REQUEST) {
            const chunk = ids.slice(i, i + MAX_IDS_PER_REQUEST);
            const sentAt = sequence;
            chunk.forEach((id) => loading.add(id));
            getWishlistStatus(chunk).then(
                (result) => {
                    if (epoch !== requestEpoch) {
                        return;
                    }
                    for (const id of chunk) {
                        loading.delete(id);
                        // Đã thêm/bỏ sau khi gửi: phản hồi này cũ hơn, giữ kết quả của thao tác ghi.
                        if ((writtenAt.get(id) ?? 0) > sentAt) {
                            continue;
                        }
                        statuses.set(
                            id,
                            clearedAt > sentAt ? false : result[id] === true,
                        );
                    }
                    emit();
                },
                () => {
                    if (epoch !== requestEpoch) {
                        return;
                    }
                    for (const id of chunk) {
                        loading.delete(id);
                        if (!statuses.has(id)) {
                            failed.add(id);
                        }
                    }
                    emit();
                },
            );
        }
    }, [customer, missingKey, userId]);

    return (productId: string) =>
        customer ? (current.get(productId.toLowerCase()) ?? null) : false;
}
