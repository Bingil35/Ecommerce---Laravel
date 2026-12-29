<?php

namespace App\Http\Requests\Checkout;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;

/**
 * Dòng giỏ được chọn và voucher theo shop, dùng cho xem trước và đặt hàng (SCRUM-91).
 */
class CheckoutRequest extends FormRequest
{
    /** Số dòng tối đa trong một lần đặt. */
    public const MAX_ITEMS = 200;

    public function authorize(): bool
    {
        // Middleware role:CUSTOMER kiểm tra quyền; service chỉ đọc giỏ của người đang đăng nhập.
        return true;
    }

    /** @return array<string, ValidationRule|array<mixed>|string> */
    public function rules(): array
    {
        return [
            'points' => ['sometimes', 'integer', 'min:0', 'max:1000000000'],
            'items' => ['required', 'array', 'min:1', 'max:'.self::MAX_ITEMS],
            'items.*' => ['required', 'string', 'uuid', 'distinct'],
            'coupons' => ['sometimes', 'array', 'max:'.self::MAX_ITEMS,
                function (string $attribute, mixed $value, Closure $fail): void {
                    foreach (array_keys(is_array($value) ? $value : []) as $shop) {
                        if (! Str::isUuid((string) $shop)) {
                            $fail('Cửa hàng áp dụng voucher không hợp lệ.');

                            return;
                        }
                    }
                }],
            'coupons.*' => ['nullable', 'string', 'max:30'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'items.required' => 'Vui lòng chọn sản phẩm để đặt hàng.',
            'items.min' => 'Vui lòng chọn sản phẩm để đặt hàng.',
            'items.max' => 'Mỗi đơn chỉ đặt tối đa '.self::MAX_ITEMS.' dòng sản phẩm.',
            'items.*.uuid' => 'Sản phẩm trong giỏ hàng không hợp lệ.',
            'items.*.distinct' => 'Một sản phẩm bị chọn hai lần.',
            'coupons.*.max' => 'Mã voucher không hợp lệ.',
        ];
    }

    /** @return list<string> */
    public function itemIds(): array
    {
        return array_values(array_map('strval', (array) $this->validated('items')));
    }

    /** @return array<string, string> */
    public function coupons(): array
    {
        $coupons = [];
        foreach ((array) ($this->validated('coupons') ?? []) as $shop => $code) {
            if (is_string($code) && trim($code) !== '') {
                $coupons[(string) $shop] = $code;
            }
        }

        return $coupons;
    }
}
