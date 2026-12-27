<?php

namespace App\Http\Requests\RecentlyViewed;

use App\Enums\RecentlyViewedSort;
use App\Services\RecentlyViewed\RecentlyViewedProducts;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * GET /api/customer/recently-viewed?limit=&q=&sort=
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
            'q' => ['nullable', 'string', 'max:100'],
            'sort' => ['nullable', Rule::enum(RecentlyViewedSort::class)],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'limit.integer' => 'Số sản phẩm phải là số nguyên.',
            'limit.between' => 'Số sản phẩm phải từ 1 đến '.RecentlyViewedProducts::MAX_LIMIT.'.',
            'q.string' => 'Từ khóa tìm kiếm không hợp lệ.',
            'q.max' => 'Từ khóa tìm kiếm tối đa 100 ký tự.',
            'sort.enum' => 'Cách sắp xếp không hợp lệ.',
        ];
    }

    public function limit(): int
    {
        return (int) ($this->validated('limit') ?? RecentlyViewedProducts::LIMIT);
    }

    /**
     * Các từ khóa (tách theo khoảng trắng, bỏ trùng): sản phẩm phải chứa đủ mọi từ trong tên,
     * giống ô tìm kiếm của storefront và wishlist.
     *
     * @return list<string>
     */
    public function terms(): array
    {
        $q = trim((string) ($this->validated('q') ?? ''));

        return array_values(array_unique(preg_split('/\s+/u', $q, -1, PREG_SPLIT_NO_EMPTY) ?: []));
    }

    public function sort(): RecentlyViewedSort
    {
        return RecentlyViewedSort::tryFrom((string) $this->validated('sort')) ?? RecentlyViewedSort::ViewedDesc;
    }
}
