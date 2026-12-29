/** Dữ liệu của /api/customer/orders (App\Services\Orders\CustomerOrders), SCRUM-95. */
export type OrderStatus =
    | 'PENDING'
    | 'CONFIRMED'
    | 'SHIPPING'
    | 'DELIVERED'
    | 'CANCELLED'
    | 'RETURNED';

export type OrderItem = {
    productName: string;
    /** Biến thể đã mua; null khi biến thể không còn (không đánh giá được). */
    variantId: string | null;
    productSlug: string | null;
    thumbnailUrl: string | null;
    sku: string | null;
    price: string;
    quantity: number;
    lineTotal: string;
    /** Chỉ có ở chi tiết đơn (SCRUM-98): đánh giá được khi đơn con đã giao và chưa đánh giá. */
    canReview?: boolean;
    review?: { id: string; rating: number } | null;
};

export type SuborderSummary = {
    id: string;
    orderCode: string;
    shop: { id: string; name: string; slug: string };
    status: OrderStatus;
    statusLabel: string;
    total: string;
    canCancel: boolean;
    canConfirmReceived: boolean;
};

export type OrderListItem = {
    id: string;
    orderCode: string;
    createdAt: string | null;
    total: string;
    paymentStatus: string;
    suborders: (SuborderSummary & { items: OrderItem[]; itemCount: number })[];
};

export type OrderPage = {
    items: OrderListItem[];
    pagination: {
        page: number;
        perPage: number;
        total: number;
        lastPage: number;
    };
};

export type OrderHistoryEntry = {
    oldStatus: OrderStatus | null;
    newStatus: OrderStatus;
    newStatusLabel: string;
    note: string | null;
    actor: string;
    createdAt: string | null;
};

export type OrderDetail = {
    id: string;
    orderCode: string;
    createdAt: string | null;
    paymentMethod: string;
    paymentStatus: string;
    subtotal: string;
    discountAmount: string;
    total: string;
    address: {
        recipientName: string | null;
        recipientPhone: string | null;
        line: string;
    } | null;
    suborders: (SuborderSummary & {
        subtotal: string;
        discountAmount: string;
        voucherCode: string | null;
        items: OrderItem[];
        history: OrderHistoryEntry[];
    })[];
};
