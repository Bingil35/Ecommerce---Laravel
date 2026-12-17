<?php

namespace App\Http\Requests\Cart;

use App\Services\Cart\CustomerCart;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class UpdateCartItemRequest extends FormRequest
{
    public function authorize(): bool
    {
        // Service chỉ tìm dòng trong giỏ của người đang đăng nhập.
        return true;
    }

    /** @return array<string, ValidationRule|array<mixed>|string> */
    public function rules(): array
    {
        return [
            'quantity' => ['required', 'integer', 'min:1', 'max:'.CustomerCart::MAX_QUANTITY],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'quantity.required' => 'Vui lòng nhập số lượng.',
            'quantity.integer' => 'Số lượng phải là số nguyên.',
            'quantity.min' => 'Số lượng tối thiểu là 1. Muốn bỏ sản phẩm, hãy bấm Xóa.',
            'quantity.max' => 'Mỗi sản phẩm chỉ đặt tối đa '.CustomerCart::MAX_QUANTITY.'.',
        ];
    }

    public function quantity(): int
    {
        return (int) $this->validated('quantity');
    }
}
