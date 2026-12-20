<?php

namespace App\Http\Requests\Cart;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class CheckCouponRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        // Mã voucher được lưu viết hoa (SaveVoucherRequest).
        if (is_string($this->input('code'))) {
            $this->merge(['code' => strtoupper(trim($this->input('code')))]);
        }
    }

    /** @return array<string, ValidationRule|array<mixed>|string> */
    public function rules(): array
    {
        return [
            'shopId' => ['required', 'string', 'uuid'],
            'code' => ['required', 'string', 'max:30'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'shopId.required' => 'Thiếu cửa hàng áp dụng voucher.',
            'shopId.uuid' => 'Cửa hàng áp dụng voucher không hợp lệ.',
            'code.required' => 'Vui lòng nhập mã voucher.',
            'code.max' => 'Mã voucher không tồn tại hoặc không áp dụng cho cửa hàng này.',
        ];
    }

    public function shopId(): string
    {
        return (string) $this->validated('shopId');
    }

    public function code(): string
    {
        return (string) $this->validated('code');
    }
}
