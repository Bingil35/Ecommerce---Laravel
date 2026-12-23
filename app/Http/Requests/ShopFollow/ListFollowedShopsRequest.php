<?php

namespace App\Http\Requests\ShopFollow;

use App\Services\ShopFollow\ShopFollows;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

/**
 * GET /api/customer/followed-shops?page=&perPage= (tham số camelCase như các API danh sách khác).
 */
class ListFollowedShopsRequest extends FormRequest
{
    public function authorize(): bool
    {
        // Middleware role:CUSTOMER kiểm tra quyền; luôn đọc danh sách của người đang đăng nhập.
        return true;
    }

    /** @return array<string, ValidationRule|array<mixed>|string> */
    public function rules(): array
    {
        return [
            'page' => ['nullable', 'integer', 'min:1'],
            'perPage' => ['nullable', 'integer', 'between:1,'.ShopFollows::MAX_PER_PAGE],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'page.integer' => 'Số trang phải là số nguyên.',
            'page.min' => 'Số trang tối thiểu là 1.',
            'perPage.integer' => 'Số mục mỗi trang phải là số nguyên.',
            'perPage.between' => 'Số mục mỗi trang phải từ 1 đến '.ShopFollows::MAX_PER_PAGE.'.',
        ];
    }

    /** Kẹp trang để (page - 1) * perPage không tràn int (như SearchProductsRequest::clampPage). */
    public function page(): int
    {
        return min((int) ($this->validated('page') ?? 1), intdiv(PHP_INT_MAX, ShopFollows::MAX_PER_PAGE));
    }

    public function perPage(): int
    {
        return (int) ($this->validated('perPage') ?? ShopFollows::PER_PAGE);
    }
}
