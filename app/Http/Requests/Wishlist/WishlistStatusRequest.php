<?php

namespace App\Http\Requests\Wishlist;

use App\Services\Wishlist\CustomerWishlist;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

/**
 * GET /api/customer/wishlist/status?productIds[]=...: trạng thái yêu thích của nhiều sản phẩm một lần.
 */
class WishlistStatusRequest extends FormRequest
{
    public function authorize(): bool
    {
        // Middleware role:CUSTOMER kiểm tra quyền; luôn đọc wishlist của người đang đăng nhập.
        return true;
    }

    /** @return array<string, ValidationRule|array<mixed>|string> */
    public function rules(): array
    {
        return [
            'productIds' => ['required', 'array', 'list', 'max:'.CustomerWishlist::MAX_STATUS_IDS],
            'productIds.*' => ['required', 'string', 'uuid'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'productIds.required' => 'Vui lòng chọn ít nhất một sản phẩm.',
            'productIds.array' => 'Danh sách sản phẩm không hợp lệ.',
            'productIds.list' => 'Danh sách sản phẩm không hợp lệ.',
            'productIds.max' => 'Chỉ kiểm tra tối đa '.CustomerWishlist::MAX_STATUS_IDS.' sản phẩm mỗi lần.',
            'productIds.*.required' => 'Mã sản phẩm không được để trống.',
            'productIds.*.string' => 'Mã sản phẩm không hợp lệ.',
            'productIds.*.uuid' => 'Mã sản phẩm không hợp lệ.',
        ];
    }

    /** @return list<string> */
    public function productIds(): array
    {
        return array_values(array_map(strval(...), $this->validated('productIds')));
    }
}
