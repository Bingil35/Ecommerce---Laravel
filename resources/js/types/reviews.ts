/** Đánh giá sản phẩm (SCRUM-98), khớp App\Services\Reviews\ProductReviews. */
export type ReviewReply = {
    content: string;
    createdAt: string | null;
    shopName: string | null;
};

export type ProductReview = {
    id: string;
    rating: number;
    content: string | null;
    createdAt: string | null;
    /** Tên đã che, ví dụ "N***n". */
    author: string;
    /** Phân loại đã mua, lưu lúc đặt hàng, ví dụ "Màu: Đỏ, Size: S". */
    variant: string | null;
    likes: number;
    reply: ReviewReply | null;
};

export type ReviewPagination = {
    page: number;
    perPage: number;
    total: number;
    lastPage: number;
};

export type ReviewSort = 'newest' | 'helpful';

export type ProductReviewPage = {
    summary: {
        average: string;
        count: number;
        distribution: { rating: number; count: number }[];
    };
    items: ProductReview[];
    pagination: ReviewPagination;
};

export type ShopReview = ProductReview & {
    product: { name: string; slug: string };
};

export type ShopReviewFilter = 'unreplied' | 'replied';

export type ShopReviewPage = {
    summary: { average: string; count: number; unreplied: number };
    items: ShopReview[];
    pagination: ReviewPagination;
};

export type ReviewLikeState = { liked: boolean; likes: number };

/** Thông báo đánh giá: khách thấy shop đã trả lời, chủ shop thấy đánh giá mới. Không có slug khi sản phẩm không còn hiện. */
export type ReviewNotification = {
    id: string;
    title: string;
    content: string;
    createdAt: string | null;
    product: { name: string; slug: string | null };
};
