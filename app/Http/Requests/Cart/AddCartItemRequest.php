<?php

namespace App\Http\Requests\Cart;

use App\Services\Cart\CustomerCart;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class AddCartItemRequest extends FormRequest
{
    public function authorize(): bool
    {
        // Middleware role:CUSTOMER kiểm tra quyền; giỏ luôn là giỏ của người đang đăng nhập.
        return true;
    }

    /** @return array<string, ValidationRule|array<mixed>|string> */
    public function rules(): array
    {
        return [
            'variantId' => ['required', 'string', 'uuid'],
            'quantity' => ['sometimes', 'integer', 'min:1', 'max:'.CustomerCart::MAX_QUANTITY],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'variantId.required' => 'Vui lòng chọn phân loại sản phẩm.',
            'variantId.uuid' => 'Phân loại sản phẩm không hợp lệ.',
            'quantity.integer' => 'Số lượng phải là số nguyên.',
            'quantity.min' => 'Số lượng tối thiểu là 1.',
            'quantity.max' => 'Mỗi sản phẩm chỉ đặt tối đa '.CustomerCart::MAX_QUANTITY.'.',
        ];
    }

    public function variantId(): string
    {
        return (string) $this->validated('variantId');
    }

    public function quantity(): int
    {
        return (int) ($this->validated('quantity') ?? 1);
    }
}
