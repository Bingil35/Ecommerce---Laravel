/** Khớp App\Enums\ShopStatus. */
export type ShopStatus =
    | 'PENDING'
    | 'ACTIVE'
    | 'REJECTED'
    | 'PAUSED'
    | 'SUSPENDED'
    | 'CLOSED';

/** Khớp App\Http\Resources\ShopResource. */
export type Shop = {
    id: string;
    shopName: string;
    slug: string;
    logoUrl: string | null;
    bannerUrl: string | null;
    phone: string | null;
    email: string | null;
    address: string | null;
    addressProvince: string | null;
    addressWard: string | null;
    addressDetail: string | null;
    status: ShopStatus;
    createdAt: string | null;
};

/** Khớp App\Http\Requests\Shop\SaveShopRequest. */
export type ShopFormData = {
    shopName: string;
    phone: string;
    email: string;
    address: string;
    addressProvince: string;
    addressWard: string;
    addressDetail: string;
};

/** Khớp App\Http\Responses\ApiResponse. */
export type ApiResponse<T> = {
    success: boolean;
    message: string;
    data: T;
};
