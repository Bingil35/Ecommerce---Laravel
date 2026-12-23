<?php

namespace App\Http\Requests\RecentlyViewed;

use App\Services\RecentlyViewed\RecentlyViewedProducts;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

/**
 * GET /api/customer/recently-viewed?limit=
 */
class ListRecentlyViewedRequest extends FormRequest
{
    public function authorize(): bool
    {
        // Middleware role:CUSTOMER kiểm tra quyền; luôn đọc lịch sử của người đang đăng nhập.
        return true;
    }

    /** @return array<string, ValidationRule|array<mixed>|string> */
    public function rules(): array
    {
        return [
            'limit' => ['nullable', 'integer', 'between:1,'.RecentlyViewedProducts::MAX_LIMIT],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'limit.integer' => 'Số sản phẩm phải là số nguyên.',
            'limit.between' => 'Số sản phẩm phải từ 1 đến '.RecentlyViewedProducts::MAX_LIMIT.'.',
        ];
    }

    public function limit(): int
    {
        return (int) ($this->validated('limit') ?? RecentlyViewedProducts::LIMIT);
    }
}
