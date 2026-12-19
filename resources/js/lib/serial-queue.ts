export type SerialQueue = {
    /** Thêm việc vào cuối hàng; trả về kết quả (hoặc lỗi) của chính việc đó. */
    run: <T>(task: () => Promise<T>) => Promise<T>;
};

/**
 * Hàng đợi chạy lần lượt: việc sau chỉ bắt đầu khi việc trước xong, kể cả khi việc trước lỗi.
 * Trang giỏ dùng chung một hàng cho sửa số lượng, xóa dòng và áp dụng voucher, để phản hồi luôn
 * được xử lý theo đúng thứ tự khách bấm và voucher luôn được kiểm tra trên giỏ mới nhất.
 */
export function createSerialQueue(): SerialQueue {
    let tail: Promise<unknown> = Promise.resolve();

    return {
        run<T>(task: () => Promise<T>): Promise<T> {
            const result = tail.then(task);
            tail = result.catch(() => undefined);

            return result;
        },
    };
}
