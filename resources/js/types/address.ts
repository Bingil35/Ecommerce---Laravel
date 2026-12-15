export type CustomerAddress = {
    id: string;
    recipientName: string | null;
    recipientPhone: string | null;
    provinceCity: string | null;
    provinceCode: string | null;
    ward: string | null;
    wardCode: string | null;
    addressDetail: string | null;
    isDefault: boolean;
    createdAt: string | null;
    updatedAt: string | null;
};

export type AddressInput = {
    recipientName: string;
    recipientPhone: string;
    provinceCity: string;
    provinceCode: string;
    ward: string;
    wardCode: string;
    addressDetail: string;
    isDefault: boolean;
};

export type AddressErrors = Partial<Record<keyof AddressInput, string>>;

export type AddressProvince = { code: string; name: string };
export type AddressWard = AddressProvince & { type: string };
