export type OrderStatus =
    | 'PENDING'
    | 'CONFIRMED'
    | 'SHIPPING'
    | 'COMPLETED'
    | 'CANCELLED'
    | 'RETURNED';

export type OrderLine = {
    id: string;
    product_id: string;
    product_name: string;
    product_slug: string | null;
    thumbnail_url: string | null;
    sku: string;
    quantity: number;
    unit_price: string;
    original_price: string | null;
    line_total: string;
};

export type OrderReview = {
    product_id: string;
    status: 'PENDING' | 'APPROVED' | 'REJECTED';
    rating: number;
    body: string;
    moderation_note: string | null;
};

export type CustomerOrder = {
    id: string;
    order_id: string;
    /** Mã riêng của đơn shop, không phải mã lần thanh toán. */
    order_code: string;
    status: OrderStatus;
    shop_name: string;
    created_at: string;
    updated_at: string;
    payment_method: string;
    subtotal: string;
    coupon_discount: string;
    points_used: number;
    points_discount: string;
    total: string;
    address: {
        recipient_name: string;
        recipient_phone: string;
        address_detail: string;
        ward: string;
        province_city: string;
    };
    lines: OrderLine[];
    reviews: OrderReview[];
};

export type CustomerOrderDetail = CustomerOrder & {
    shipping_fee: string;
    points_refunded: boolean;
    history: { to_status: OrderStatus; created_at: string | null }[];
};
