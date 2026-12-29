import type { OrderHistoryEntry, OrderStatus } from '@/types/orders';

export type ShopOrder = {
    id: string;
    code: string;
    status: OrderStatus;
    statusLabel: string;
    recipient: string | null;
    itemCount: number;
    total: string;
    createdAt: string | null;
};

export type ShopOrderDetail = ShopOrder & {
    nextStatus: 'CONFIRMED' | 'SHIPPING' | null;
    phone: string | null;
    address: string;
    paymentMethod: string | null;
    subtotal: string;
    originalSubtotal: string;
    productDiscount: string;
    discount: string;
    shippingFee: string;
    items: {
        id: string;
        name: string;
        sku: string | null;
        options: { name: string; value: string }[];
        optionsRecordedAtCheckout: boolean;
        variantImageUrl: string | null;
        productImageUrl: string | null;
        quantity: number;
        price: string;
        originalPrice: string | null;
        productDiscount: string;
        subtotal: string;
        total: string;
    }[];
    history: (Omit<OrderHistoryEntry, 'oldStatus' | 'newStatus'> & {
        id: string;
        oldStatus: string | null;
    })[];
};
