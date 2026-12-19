<?php

namespace App\Http\Requests\Checkout;

use Illuminate\Contracts\Validation\ValidationRule;

class PlaceOrderRequest extends CheckoutRequest
{
    /** @return array<string, ValidationRule|array<mixed>|string> */
    public function rules(): array
    {
        return [
            ...parent::rules(),
            'addressId' => ['required', 'string', 'uuid'],
            // Tổng tiền khách đã xem ở bước xem trước; khác tổng mới tính thì không đặt.
            'expectedTotal' => ['sometimes', 'string', 'regex:/\A[0-9]{1,16}(\.[0-9]{1,2})?\z/'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            ...parent::messages(),
            'addressId.required' => 'Vui lòng chọn địa chỉ nhận hàng.',
            'addressId.uuid' => 'Vui lòng chọn địa chỉ nhận hàng trong sổ địa chỉ của bạn.',
            'expectedTotal.regex' => 'Tổng tiền không hợp lệ. Vui lòng tải lại trang.',
        ];
    }

    public function addressId(): string
    {
        return (string) $this->validated('addressId');
    }

    public function expectedTotal(): ?string
    {
        $total = $this->validated('expectedTotal');

        return is_string($total) ? $total : null;
    }
}
