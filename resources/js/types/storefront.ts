/** Dữ liệu của /api/public/* (App\Services\Storefront\PublicStorefront). */
export type PublicCategory = {
    id: string;
    name: string;
    slug: string;
    imageUrl: string | null;
    children: PublicCategory[];
};

export type PublicBrand = {
    id: string;
    name: string;
    slug: string;
    logoUrl: string | null;
};

export type PublicBanner = {
    id: string;
    title: string | null;
    imageUrl: string;
    priority: number;
};

export type PublicShop = {
    id: string;
    name: string;
    slug: string;
    logoUrl: string | null;
    bannerUrl: string | null;
    addressProvince: string | null;
    ratingAverage: string;
    ratingCount: number;
    followersCount: number;
};

type Ref = { id: string; name: string; slug: string };

export type PublicProduct = {
    id: string;
    name: string;
    slug: string;
    thumbnailUrl: string | null;
    isFeatured: boolean;
    ratingAverage: string;
    ratingCount: number;
    price: string;
    comparePrice: string | null;
    availableStock: number;
    category: Ref | null;
    brand: Ref | null;
    shop: Ref;
    tags: Ref[];
};

export type PublicShopLocation = {
    province: string;
    shopCount: number;
    productCount: number;
};

export type PublicHome = {
    categories: PublicCategory[];
    brands: PublicBrand[];
    banners: PublicBanner[];
    shops: PublicShop[];
    featuredProducts: PublicProduct[];
    newProducts: PublicProduct[];
};

export type PublicPage<T> = {
    items: T[];
    pagination: {
        page: number;
        perPage: number;
        total: number;
        lastPage: number;
    };
};

/** /api/public/products/{slug} (App\Services\Storefront\ProductDetail), SCRUM-79. */
export type PublicProductVariant = {
    flashSale?: import('./flash-sale').FlashOffer;
    id: string;
    sku: string;
    price: string;
    comparePrice: string | null;
    availableStock: number;
    /** Giá trị của từng thuộc tính, cùng thứ tự với options. */
    values: string[];
    /** Ảnh riêng của biến thể (id trong media), nếu người bán có gắn. */
    mediaId: string | null;
};

export type PublicProductMedia = {
    id: string;
    type: 'image' | 'video';
    url: string;
    isCover: boolean;
};

export type PublicProductDetail = {
    id: string;
    name: string;
    slug: string;
    description: string | null;
    thumbnailUrl: string | null;
    isFeatured: boolean;
    ratingAverage: string;
    ratingCount: number;
    price: string | null;
    comparePrice: string | null;
    priceMax: string | null;
    availableStock: number;
    categoryTrail: Ref[];
    brand: (Ref & { logoUrl: string | null }) | null;
    shop: PublicShop;
    tags: Ref[];
    media: PublicProductMedia[];
    options: { name: string; values: string[] }[];
    variants: PublicProductVariant[];
};
