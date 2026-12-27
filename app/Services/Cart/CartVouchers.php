<?php

namespace App\Services\Cart;

use App\Models\Coupon;
use App\Models\Shop;
use App\Models\User;
use App\Services\Vouchers\VoucherMoney;
use App\Services\Vouchers\VoucherRedemption;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Validation\ValidationException;

/**
 * Voucher shop cho khách xem và kiểm tra trước khi đặt hàng (SCRUM-91).
 *
 * Chỉ tính thử: không trừ lượt dùng. Lượt dùng chỉ bị trừ khi đặt hàng (VoucherRedemption::redeemForCheckout).
 * Voucher toàn sàn thuộc SCRUM-146, chưa có.
 *
 * @phpstan-type CartVoucher array{id: string, code: string, shopId: string, shopName: string, discountType: string, discountValue: int, minimumOrder: string|null, maximumDiscount: string|null, endAt: string|null, eligible: bool, estimatedDiscount: string|null, reason: string|null}
 */
class CartVouchers
{
    public function __construct(private CustomerCart $cart, private VoucherRedemption $redemption) {}

    /**
     * Voucher đang phát hành của các shop có trong giỏ (hoặc của một shop), kèm số tiền giảm ước tính với giỏ hiện tại.
     *
     * @return list<CartVoucher>
     */
    public function available(User $user, ?string $shopId = null): array
    {
        if ($user->coupon_restricted) {
            return [];
        }
        $subtotals = collect($this->cart->show($user)['shops'])->mapWithKeys(fn (array $shop) => [$shop['shop']['id'] => $shop['subtotal']]);
        $shops = $shopId === null ? $subtotals->keys()->all() : [$shopId];

        $names = Shop::query()->whereIn('id', $shops)->pluck('shop_name', 'id');

        return array_values($this->issued()->whereIn('shop_id', $shops)
            ->orderBy('shop_id')->orderBy('end_at')->orderBy('code')->get()
            ->map(fn (Coupon $coupon) => $this->present($coupon, (string) $subtotals->get((string) $coupon->shop_id, '0.00'),
                (string) $names->get((string) $coupon->shop_id, '')))
            ->sortByDesc(fn (array $voucher) => [$voucher['eligible'], VoucherMoney::cents($voucher['estimatedDiscount'] ?? '0')])
            ->values()->all());
    }

    /**
     * Kiểm tra một mã với phần giỏ của shop đó.
     *
     * @return array{couponId: string, code: string, shopId: string, subtotal: string, discountAmount: string, total: string}
     */
    public function check(User $user, string $shopId, string $code): array
    {
        if ($user->coupon_restricted) {
            throw ValidationException::withMessages(['code' => 'Tài khoản đang bị hạn chế sử dụng voucher.']);
        }
        $subtotal = $this->cart->shopSubtotal($user, $shopId);
        ['coupon' => $coupon, 'discount' => $discount] = $this->quoteCode($shopId, $code, $subtotal);

        return [
            'couponId' => $coupon->id,
            'code' => $coupon->code,
            'shopId' => $shopId,
            'subtotal' => $subtotal,
            'discountAmount' => $discount,
            'total' => VoucherMoney::decimal(VoucherMoney::cents($subtotal) - VoucherMoney::cents($discount)),
        ];
    }

    /**
     * Tính thử một mã voucher shop với tiền hàng cho trước; dùng chung cho giỏ hàng và checkout.
     *
     * @return array{coupon: Coupon, discount: string}
     *
     * @throws ValidationException với khóa "code" và lý do tiếng Việt
     */
    public function quoteCode(string $shopId, string $code, string $subtotal): array
    {
        $coupon = Coupon::query()->where('scope', 'SHOP')->where('shop_id', $shopId)
            ->where('code', strtoupper(trim($code)))->first();
        if ($coupon === null) {
            throw ValidationException::withMessages(['code' => 'Mã voucher không tồn tại hoặc không áp dụng cho cửa hàng này.']);
        }
        if (VoucherMoney::cents($subtotal) === 0) {
            throw ValidationException::withMessages(['code' => 'Giỏ hàng chưa có sản phẩm mua được của cửa hàng này.']);
        }

        $discount = $this->quote($coupon, $shopId, $subtotal);
        if ($discount === null) {
            throw ValidationException::withMessages(['code' => $this->reason($coupon, $subtotal)
                ?? 'Voucher không khả dụng: kiểm tra trạng thái, thời hạn, đơn tối thiểu và hạn mức.']);
        }

        return ['coupon' => $coupon, 'discount' => $discount];
    }

    /**
     * Voucher shop đang phát hành: bật, trong thời hạn, còn lượt, shop đang mở bán.
     *
     * @return Builder<Coupon>
     */
    private function issued(): Builder
    {
        $now = now();

        return Coupon::query()->where('scope', 'SHOP')->where('status', 'ACTIVE')
            ->whereIn('shop_id', Shop::query()->openForSales()->select('id'))
            ->where(fn (Builder $query) => $query->whereNull('start_at')->orWhere('start_at', '<=', $now))
            ->where(fn (Builder $query) => $query->whereNull('end_at')->orWhere('end_at', '>', $now))
            ->where(fn (Builder $query) => $query->whereNull('usage_limit')->orWhereColumn('used_count', '<', 'usage_limit'));
    }

    /** @return CartVoucher */
    private function present(Coupon $coupon, string $subtotal, string $shopName): array
    {
        $discount = VoucherMoney::cents($subtotal) === 0 ? null : $this->quote($coupon, (string) $coupon->shop_id, $subtotal);

        return [
            'id' => $coupon->id,
            'code' => $coupon->code,
            'shopId' => (string) $coupon->shop_id,
            'shopName' => $shopName,
            'discountType' => $coupon->discount_type,
            'discountValue' => $coupon->discount_value,
            'minimumOrder' => $coupon->minimum_order,
            'maximumDiscount' => $coupon->maximum_discount,
            'endAt' => $coupon->end_at?->toIso8601String(),
            'eligible' => $discount !== null,
            'estimatedDiscount' => $discount,
            'reason' => $discount === null ? ($this->reason($coupon, $subtotal) ?? 'Voucher hiện không áp dụng được.') : null,
        ];
    }

    /** Số tiền giảm theo quy tắc chung của VoucherRedemption, null nếu không áp dụng được. */
    private function quote(Coupon $coupon, string $shopId, string $subtotal): ?string
    {
        try {
            return $this->redemption->quote($coupon->id, $shopId, $subtotal);
        } catch (ValidationException) {
            return null;
        }
    }

    private function reason(Coupon $coupon, string $subtotal): ?string
    {
        $cents = VoucherMoney::cents($subtotal);
        if ($cents === 0) {
            return 'Thêm sản phẩm của cửa hàng vào giỏ để dùng mã này.';
        }
        if ($coupon->minimum_order !== null && $cents < VoucherMoney::cents($coupon->minimum_order)) {
            $missing = VoucherMoney::cents($coupon->minimum_order) - $cents;

            return 'Mua thêm '.number_format(intdiv($missing + 99, 100), 0, ',', '.').'₫ để dùng mã này.';
        }

        return null;
    }
}
