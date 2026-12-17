/**
 * Danh mục tỉnh/thành và xã/phường sau sắp xếp 2025, cùng nguồn với bản Spring.
 * Chỉ dùng để gợi ý khi nhập: nguồn này lỗi thì người dùng vẫn tự gõ địa chỉ được.
 */
const API = 'https://www.tinhthanhpho.com/api/v1/new-provinces';

export type Province = { code: string; name: string };

type Ward = { name: string; type: string };

const cache = new Map<string, Promise<unknown[]>>();

function fetchList<T>(url: string): Promise<T[]> {
    const cached = cache.get(url);

    if (cached) {
        return cached as Promise<T[]>;
    }

    const request = fetch(url, { headers: { Accept: 'application/json' } })
        .then(async (response) => {
            const payload = (await response.json()) as { data?: T[] };

            if (!response.ok || !Array.isArray(payload.data)) {
                throw new Error('Không tải được danh mục địa chỉ.');
            }

            return payload.data;
        })
        .catch((error: unknown) => {
            // Không giữ kết quả lỗi để lần sau thử lại được.
            cache.delete(url);
            throw error;
        });

    cache.set(url, request);

    return request;
}

export async function getProvinces(): Promise<Province[]> {
    const provinces = await fetchList<Province>(`${API}?limit=100`);

    return provinces
        .map(({ code, name }) => ({ code, name }))
        .sort((a, b) => a.name.localeCompare(b.name, 'vi'));
}

/** Tên đầy đủ, ví dụ "Phường Hoàn Kiếm". */
export async function getWardNames(provinceCode: string): Promise<string[]> {
    const wards = await fetchList<Ward>(
        `${API}/${encodeURIComponent(provinceCode)}/wards?limit=5000`,
    );

    return wards
        .map(({ name, type }) => `${type} ${name}`)
        .sort((a, b) => a.localeCompare(b, 'vi'));
}
