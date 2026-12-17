<?php

namespace App\Services\Vouchers;

use App\Models\Coupon;
use Illuminate\Validation\ValidationException;

final class VoucherMoney
{
    // Matches the catalog's 12 integral digits. Integer cents keep percentage
    // multiplication within PHP's 64-bit range, without floating-point rounding.
    public static function cents(string $amount): int
    {
        if (! preg_match('/\A([0-9]{1,12})(?:\.([0-9]{1,2}))?\z/', $amount, $parts)) {
            throw ValidationException::withMessages(['coupon' => 'Giá trị đơn hàng không hợp lệ.']);
        }

        return ((int) $parts[1] * 100) + (int) str_pad($parts[2] ?? '', 2, '0');
    }

    public static function decimal(int $cents): string
    {
        return intdiv($cents, 100).'.'.str_pad((string) ($cents % 100), 2, '0', STR_PAD_LEFT);
    }

    public static function discount(Coupon $coupon, int $subtotal): string
    {
        $discount = $coupon->discount_type === 'PERCENTAGE'
            ? intdiv($subtotal * $coupon->discount_value + 50, 100)
            : $coupon->discount_value * 100;

        if ($coupon->maximum_discount !== null) {
            $discount = min($discount, self::cents($coupon->maximum_discount));
        }

        return self::decimal(min($subtotal, $discount));
    }
}
