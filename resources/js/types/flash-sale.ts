export type FlashOffer = {
    serverNow?: string;
    offerId: string;
    campaignId: string;
    variantId: string;
    name: string;
    productName: string;
    productSlug: string;
    thumbnailUrl: string | null;
    sku: string;
    shopName: string;
    startAt: string;
    endAt: string;
    originalPrice: string;
    salePrice: string;
    quota: number;
    remainingQuota: number;
    perCustomerLimit: number;
    purchasableQuantity: number;
};
export type FlashCampaign = {
    id: string;
    name: string;
    state: 'SCHEDULED' | 'LIVE' | 'ENDED';
    startAt: string;
    endAt: string;
    items: FlashOffer[];
};
