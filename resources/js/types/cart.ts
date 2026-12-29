/** Dữ liệu của /api/customer/cart (App\Services\Cart\CustomerCart), SCRUM-91. */
export type CartIssue = 'UNAVAILABLE' | 'OUT_OF_STOCK' | 'INSUFFICIENT_STOCK';

export type CartItem = {
    flashSale?: import('./flash-sale').FlashOffer;
    id: string;
    variantId: string;
    productId: string;
    productName: string;
    productSlug: string;
    thumbnailUrl: string | null;
    sku: string;
    options: { name: string; value: string }[];
    price: string;
    comparePrice: string | null;
    quantity: number;
    availableStock: number;
    lineTotal: string;
    purchasable: boolean;
    issue: CartIssue | null;
    issueMessage: string | null;
};

export type CartShop = {
    shop: { id: string; name: string; slug: string };
    items: CartItem[];
    /** Số lượng các dòng còn mua được. */
    itemCount: number;
    subtotal: string;
};

export type Cart = {
    shops: CartShop[];
    itemCount: number;
    subtotal: string;
};

/** /api/customer/coupons (App\Services\Cart\CartVouchers). */
export type CartVoucher = {
    id: string;
    code: string;
    shopId: string;
    shopName: string;
    discountType: 'PERCENTAGE' | 'FIXED';
    discountValue: number;
    minimumOrder: string | null;
    maximumDiscount: string | null;
    endAt: string | null;
    eligible: boolean;
    estimatedDiscount: string | null;
    reason: string | null;
};

/** /api/customer/coupons/validate. */
export type CheckedVoucher = {
    couponId: string;
    code: string;
    shopId: string;
    subtotal: string;
    discountAmount: string;
    total: string;
};

/** /api/customer/checkout/preview (App\Services\Checkout\Checkout), SCRUM-91. */
export type CheckoutShop = {
    shop: { id: string; name: string; slug: string };
    items: CartItem[];
    subtotal: string;
    voucher: { code: string; discountAmount: string } | null;
    voucherError: string | null;
    discountAmount: string;
    total: string;
};

export type CheckoutPreview = {
    pointsUsed?: number;
    pointsDiscount?: string;
    shops: CheckoutShop[];
    itemCount: number;
    subtotal: string;
    discountAmount: string;
    total: string;
};

/** POST /api/customer/orders. */
export type PlacedOrder = {
    orderId: string;
    orderCode: string;
    subtotal: string;
    discountAmount: string;
    total: string;
    paymentMethod: 'COD';
};

/** Props của trang đặt hàng thành công. */
export type OrderSummary = {
    id: string;
    orderCode: string;
    createdAt: string;
    paymentMethod: string;
    subtotal: string;
    discountAmount: string;
    total: string;
    address: {
        recipientName: string | null;
        recipientPhone: string | null;
        line: string;
    } | null;
    suborders: {
        id: string;
        orderCode: string;
        shopName: string;
        status: string;
        subtotal: string;
        discountAmount: string;
        total: string;
        items: {
            productName: string;
            price: string;
            quantity: number;
            total: string;
        }[];
    }[];
};
