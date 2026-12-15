import { SESSION_EXPIRED_KEY } from '@/lib/auth-config';
import { isSessionExpired, NETWORK_ERROR_MESSAGE } from '@/lib/auth-form';
import { login } from '@/routes';
import type {
    AddressErrors,
    AddressInput,
    CustomerAddress,
} from '@/types/address';

const endpoint = '/api/customer/addresses';
const fields: (keyof AddressInput)[] = [
    'recipientName',
    'recipientPhone',
    'provinceCity',
    'provinceCode',
    'ward',
    'wardCode',
    'addressDetail',
    'isDefault',
];

export class AddressApiError extends Error {
    constructor(
        message: string,
        public readonly errors: AddressErrors = {},
    ) {
        super(message);
        this.name = 'AddressApiError';
    }
}

function isRecord(value: unknown): value is Record<string, unknown> {
    return typeof value === 'object' && value !== null && !Array.isArray(value);
}

function csrfToken(): string {
    const cookie = document.cookie
        .split('; ')
        .find((item) => item.startsWith('XSRF-TOKEN='));
    return cookie ? decodeURIComponent(cookie.slice('XSRF-TOKEN='.length)) : '';
}

export async function requestAddressData<T>(
    url: string,
    method = 'GET',
    body?: AddressInput,
    signal?: AbortSignal,
): Promise<T> {
    let response: Response;

    try {
        response = await fetch(url, {
            method,
            credentials: 'same-origin',
            signal,
            headers: {
                Accept: 'application/json',
                ...(method !== 'GET' ? { 'X-XSRF-TOKEN': csrfToken() } : {}),
                ...(body ? { 'Content-Type': 'application/json' } : {}),
            },
            ...(body ? { body: JSON.stringify(body) } : {}),
        });
    } catch (error) {
        if (signal?.aborted) throw error;
        throw new AddressApiError(NETWORK_ERROR_MESSAGE);
    }

    if (isSessionExpired(response.status)) {
        sessionStorage.setItem(SESSION_EXPIRED_KEY, String(Date.now()));
        window.location.assign(login.url());
        throw new AddressApiError(
            'Phiên đăng nhập đã hết hạn. Vui lòng đăng nhập lại.',
        );
    }

    const payload: unknown = await response.json().catch(() => null);

    if (!response.ok) {
        const errors: AddressErrors = {};
        const validation =
            response.status === 422 &&
            isRecord(payload) &&
            isRecord(payload.errors)
                ? payload.errors
                : {};
        for (const field of fields) {
            const messages = validation[field];
            if (Array.isArray(messages) && typeof messages[0] === 'string')
                errors[field] = messages[0];
        }
        const message = addressHttpErrorMessage(response.status);
        throw new AddressApiError(message, errors);
    }

    if (
        !isRecord(payload) ||
        payload.success !== true ||
        !('data' in payload)
    ) {
        throw new AddressApiError(
            'Phản hồi từ máy chủ không hợp lệ. Vui lòng tải lại danh sách.',
        );
    }

    return payload.data as T;
}

function addressHttpErrorMessage(status: number): string {
    // Không đưa nguyên exception/SQL hoặc thông báo mặc định tiếng Anh lên giao diện.
    if (status === 403)
        return 'Bạn chưa đủ điều kiện truy cập. Vui lòng kiểm tra trạng thái tài khoản và xác minh email.';
    if (status === 404)
        return 'Không tìm thấy địa chỉ. Vui lòng tải lại danh sách.';
    if (status === 409)
        return 'Dữ liệu đã thay đổi. Vui lòng tải lại danh sách và thử lại.';
    if (status === 422) return 'Vui lòng kiểm tra thông tin địa chỉ.';
    if (status === 429)
        return 'Bạn thao tác quá nhanh. Vui lòng chờ một lát rồi thử lại.';
    if (status === 503)
        return 'Tạm thời không tải được danh mục tỉnh/thành, xã/phường. Vui lòng thử lại sau.';
    if (status >= 500)
        return 'Không thể xử lý địa chỉ lúc này. Vui lòng thử lại sau.';
    return 'Không thể xử lý yêu cầu. Vui lòng tải lại trang và thử lại.';
}

export const customerAddresses = {
    async list(signal?: AbortSignal): Promise<CustomerAddress[]> {
        const data = await requestAddressData<unknown>(
            endpoint,
            'GET',
            undefined,
            signal,
        );
        if (!Array.isArray(data)) {
            throw new AddressApiError(
                'Không đọc được danh sách địa chỉ. Vui lòng thử tải lại.',
            );
        }
        return data.map((address: unknown) => decodeAddress(address));
    },
    async save(input: AddressInput, id?: string): Promise<CustomerAddress> {
        return decodeAddress(
            await requestAddressData<unknown>(
                id ? `${endpoint}/${encodeURIComponent(id)}` : endpoint,
                id ? 'PUT' : 'POST',
                input,
            ),
        );
    },
    remove: (id: string) =>
        requestAddressData<null>(
            `${endpoint}/${encodeURIComponent(id)}`,
            'DELETE',
        ),
    async setDefault(id: string): Promise<CustomerAddress> {
        return decodeAddress(
            await requestAddressData<unknown>(
                `${endpoint}/${encodeURIComponent(id)}/default`,
                'PUT',
            ),
        );
    },
};

function decodeAddress(value: unknown): CustomerAddress {
    const nullableFields = [
        'recipientName',
        'recipientPhone',
        'provinceCity',
        'provinceCode',
        'ward',
        'wardCode',
        'addressDetail',
        'createdAt',
        'updatedAt',
    ];
    if (
        !isRecord(value) ||
        typeof value.id !== 'string' ||
        typeof value.isDefault !== 'boolean' ||
        !nullableFields.every(
            (field) =>
                value[field] === null || typeof value[field] === 'string',
        )
    ) {
        throw new AddressApiError(
            'Dữ liệu địa chỉ không hợp lệ. Vui lòng tải lại danh sách.',
        );
    }
    return value as CustomerAddress;
}

export function addressErrorMessage(error: unknown): string {
    return error instanceof AddressApiError
        ? error.message
        : NETWORK_ERROR_MESSAGE;
}
