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
