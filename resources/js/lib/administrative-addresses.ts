import type { AddressProvince, AddressWard } from '@/types/address';

const endpoint = 'https://www.tinhthanhpho.com/api/v1/new-provinces';
let provincesRequest: Promise<AddressProvince[]> | undefined;
const wardRequests = new Map<string, Promise<AddressWard[]>>();

async function catalog(url: string): Promise<Record<string, unknown>[]> {
    const response = await fetch(url, {
        headers: { Accept: 'application/json' },
        signal: AbortSignal.timeout(10000),
    });
    const payload: unknown = await response.json();
    if (
        !response.ok ||
        typeof payload !== 'object' ||
        payload === null ||
        !('success' in payload) ||
        payload.success !== true ||
        !('data' in payload) ||
        !Array.isArray(payload.data) ||
        payload.data.length === 0
    ) {
        throw new Error('Không tải được danh mục địa chỉ.');
    }
    return payload.data.map((item: unknown) => {
        if (
            typeof item !== 'object' ||
            item === null ||
            !('code' in item) ||
            typeof item.code !== 'string' ||
            !('name' in item) ||
            typeof item.name !== 'string'
        )
            throw new Error('Danh mục địa chỉ không hợp lệ.');
        return item as Record<string, unknown>;
    });
}

export function getAddressProvinces(): Promise<AddressProvince[]> {
    provincesRequest ??= catalog(`${endpoint}?limit=100`)
        .then((items) =>
            items
                .map((item) => ({
                    code: String(item.code),
                    name: String(item.name),
                }))
                .sort((first, second) =>
                    first.name.localeCompare(second.name, 'vi'),
                ),
        )
        .catch((error: unknown) => {
            provincesRequest = undefined;
            throw error;
        });
    return provincesRequest;
}

export function getAddressWards(provinceCode: string): Promise<AddressWard[]> {
    let request = wardRequests.get(provinceCode);
    if (!request) {
        request = catalog(
            `${endpoint}/${encodeURIComponent(provinceCode)}/wards?limit=5000`,
        )
            .then((items) =>
                items
                    .map((item) => {
                        if (
                            typeof item.type !== 'string' ||
                            item.province_code !== provinceCode
                        )
                            throw new Error('Danh mục xã/phường không hợp lệ.');
                        return {
                            code: String(item.code),
                            name: String(item.name),
                            type: item.type,
                        };
                    })
                    .sort((first, second) =>
                        first.name.localeCompare(second.name, 'vi'),
                    ),
            )
            .catch((error: unknown) => {
                wardRequests.delete(provinceCode);
                throw error;
            });
        wardRequests.set(provinceCode, request);
    }
    return request;
}
