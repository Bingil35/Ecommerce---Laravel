<?php

namespace App\Http\Requests\Wishlist;

use App\Enums\WishlistSort;
use App\Services\Wishlist\CustomerWishlist;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * GET /api/customer/wishlist?q=&sort=&categoryId=&priceFrom=&priceTo=&inStock=&page=&perPage=
 * (tham số camelCase như các API danh sách khác). Từ khóa, giá và còn hàng cùng định nghĩa với
 * GET /api/public/products (SCRUM-75); priceFrom/priceTo khác tên priceMin/priceMax vì mỗi mục wishlist
 * đã có trường priceMax (giá cao nhất của biến thể).
 *
 * @phpstan-import-type WishlistFilters from CustomerWishlist
 */
class ListWishlistRequest extends FormRequest
{
    /** Giới hạn của DECIMAL(18,2), như SearchProductsRequest. */
    private const MAX_PRICE = 9999999999999999;

    public function authorize(): bool
    {
        // Middleware role:CUSTOMER kiểm tra quyền; luôn đọc wishlist của người đang đăng nhập.
        return true;
    }

    /** @return array<string, ValidationRule|array<mixed>|string> */
    public function rules(): array
    {
        return [
            'q' => ['nullable', 'string', 'max:100'],
            'sort' => ['nullable', Rule::enum(WishlistSort::class)],
            'categoryId' => ['nullable', 'string', 'uuid'],
            'priceFrom' => ['nullable', 'numeric', 'min:0', 'max:'.self::MAX_PRICE],
            'priceTo' => ['nullable', 'numeric', 'min:0', 'max:'.self::MAX_PRICE],
            'inStock' => ['nullable', 'in:true,false,1,0'],
            'page' => ['nullable', 'integer', 'min:1'],
            'perPage' => ['nullable', 'integer', 'between:1,'.CustomerWishlist::MAX_PER_PAGE],
        ];
    }

    /** @return list<callable(Validator): void> */
    public function after(): array
    {
        return [function (Validator $validator): void {
            $from = $this->input('priceFrom');
            $to = $this->input('priceTo');
            if (is_numeric($from) && is_numeric($to) && (float) $from > (float) $to && ! $validator->errors()->has('priceTo')) {
                $validator->errors()->add('priceTo', 'Giá đến phải lớn hơn hoặc bằng giá từ.');
            }
        }];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'q.string' => 'Từ khóa không hợp lệ.',
            'q.max' => 'Từ khóa tối đa 100 ký tự.',
            'sort.enum' => 'Kiểu sắp xếp không hợp lệ.',
            'categoryId.string' => 'Danh mục không hợp lệ.',
            'categoryId.uuid' => 'Danh mục không hợp lệ.',
            'priceFrom.numeric' => 'Giá từ phải là số.',
            'priceFrom.min' => 'Giá từ không được âm.',
            'priceFrom.max' => 'Giá từ quá lớn.',
            'priceTo.numeric' => 'Giá đến phải là số.',
            'priceTo.min' => 'Giá đến không được âm.',
            'priceTo.max' => 'Giá đến quá lớn.',
            'inStock.in' => 'Giá trị lọc còn hàng không hợp lệ.',
            'page.integer' => 'Số trang phải là số nguyên.',
            'page.min' => 'Số trang tối thiểu là 1.',
            'perPage.integer' => 'Số mục mỗi trang phải là số nguyên.',
            'perPage.between' => 'Số mục mỗi trang phải từ 1 đến '.CustomerWishlist::MAX_PER_PAGE.'.',
        ];
    }

    /**
     * Bộ lọc đã chuẩn hóa; giá trị rỗng nghĩa là không lọc.
     *
     * @return WishlistFilters
     */
    public function filters(): array
    {
        $data = $this->validated();

        return [
            'q' => array_values(array_unique(preg_split('/\s+/u', trim((string) ($data['q'] ?? '')), -1, PREG_SPLIT_NO_EMPTY) ?: [])),
            'categoryId' => isset($data['categoryId']) ? strtolower((string) $data['categoryId']) : null,
            'priceFrom' => isset($data['priceFrom']) ? (string) $data['priceFrom'] : null,
            'priceTo' => isset($data['priceTo']) ? (string) $data['priceTo'] : null,
            'inStock' => isset($data['inStock']) ? filter_var($data['inStock'], FILTER_VALIDATE_BOOLEAN) : null,
            'sort' => WishlistSort::tryFrom((string) ($data['sort'] ?? '')) ?? WishlistSort::Newest,
        ];
    }

    /** Kẹp trang để (page - 1) * perPage không tràn int (như SearchProductsRequest::clampPage). */
    public function page(): int
    {
        return min((int) ($this->validated('page') ?? 1), intdiv(PHP_INT_MAX, CustomerWishlist::MAX_PER_PAGE));
    }

    public function perPage(): int
    {
        return (int) ($this->validated('perPage') ?? CustomerWishlist::PER_PAGE);
    }
}
