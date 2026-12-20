<?php

namespace App\Http\Requests\RecentlyViewed;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

/**
 * POST /api/customer/recently-viewed với body {productId} (camelCase như variantId của giỏ hàng).
 */
class RecordRecentlyViewedRequest extends FormRequest
{
    public function authorize(): bool
    {
        // Middleware role:CUSTOMER kiểm tra quyền; luôn ghi lịch sử của người đang đăng nhập.
        return true;
    }

    /** @return array<string, ValidationRule|array<mixed>|string> */
    public function rules(): array
    {
        return [
            'productId' => ['required', 'string', 'uuid'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'productId.required' => 'Vui lòng chọn sản phẩm.',
            'productId.string' => 'Mã sản phẩm không hợp lệ.',
            'productId.uuid' => 'Mã sản phẩm không hợp lệ.',
        ];
    }

    public function productId(): string
    {
        return (string) $this->validated('productId');
    }
}
