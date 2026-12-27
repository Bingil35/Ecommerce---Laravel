<?php

namespace App\Services\Vouchers;

use App\Models\Coupon;
use App\Models\Shop;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use stdClass;

class VoucherRedemption
{
    public function quote(string $couponId, string $shopId, string $subtotal): string
    {
        $cents = VoucherMoney::cents($subtotal);
        $coupon = $this->available($couponId, $shopId, VoucherMoney::decimal($cents))->first();
        if ($coupon === null) {
            $this->unavailable();
        }

        return VoucherMoney::discount($coupon, $cents);
    }

    /**
     * Internal checkout integration, deliberately not an HTTP endpoint.
     * The caller must verify the buyer's order/suborder and calculate this shop's
     * merchandise subtotal server-side, then call inside the order transaction.
     * Any outer rollback also reverts the counter and redemption record.
     * A retry of the same coupon/suborder returns the original discount once.
     */
    public function redeemForCheckout(string $couponId, string $shopId, User $buyer, string $orderId, string $suborderId, string $subtotal): string
    {
        if (! Str::isUuid($orderId) || ! Str::isUuid($suborderId)) {
            throw ValidationException::withMessages(['coupon' => 'Thông tin đơn hàng áp dụng voucher không hợp lệ.']);
        }
        $cents = VoucherMoney::cents($subtotal);
        $amount = VoucherMoney::decimal($cents);

        return DB::transaction(function () use ($couponId, $shopId, $buyer, $orderId, $suborderId, $amount, $cents): string {
            // The quota is tested by the write, against the latest committed row.
            // No read-then-increment window; this also serializes SQLite writers.
            $updated = $this->available($couponId, $shopId, $amount)
                ->whereExists(fn (QueryBuilder $query) => $query->selectRaw('1')->from('users')->where('id', $buyer->id)
                    ->where('coupon_restricted', false)->where('status', User::STATUS_ACTIVE)->whereNotNull('email_verified_at'))
                ->whereNotExists(fn (QueryBuilder $query) => $query->selectRaw('1')->from('couponredemtions')
                    ->where('coupon_id', $couponId)->where('suborder_id', $suborderId))
                ->increment('used_count', 1);

            $coupon = Coupon::query()->whereKey($couponId)->where('shop_id', $shopId)->where('scope', 'SHOP')->lockForUpdate()->first();
            if ($coupon === null) {
                $this->unavailable();
            }
            $previous = DB::table('couponredemtions')->where('coupon_id', $couponId)->where('suborder_id', $suborderId)->lockForUpdate()->first();
            if ($previous !== null) {
                return $this->repeat($previous, $buyer, $orderId, $amount);
            }
            if ($updated !== 1) {
                $this->unavailable();
            }
            $discount = VoucherMoney::discount($coupon, $cents);
            DB::table('couponredemtions')->insert([
                'id' => (string) Str::uuid(), 'coupon_id' => $coupon->id, 'user_id' => $buyer->id,
                'order_id' => $orderId, 'suborder_id' => $suborderId, 'order_subtotal' => $amount,
                'discount_amount' => $discount, 'redeemed_at' => now(),
            ]);

            return $discount;
        }, 5);
    }

    /** @return Builder<Coupon> */
    private function available(string $id, string $shop, string $subtotal): Builder
    {
        $at = now();

        return Coupon::query()->whereKey($id)->where('shop_id', $shop)->where('scope', 'SHOP')->where('status', 'ACTIVE')
            ->whereIn('shop_id', Shop::query()->openForSales()->whereHas('owner', fn ($owner) => $owner->whereNotNull('email_verified_at'))->select('id'))
            ->where(fn (Builder $query) => $query->whereNull('start_at')->orWhere('start_at', '<=', $at))
            ->where(fn (Builder $query) => $query->whereNull('end_at')->orWhere('end_at', '>', $at))
            ->where(fn (Builder $query) => $query->whereNull('minimum_order')->orWhere('minimum_order', '<=', $subtotal))
            ->where(fn (Builder $query) => $query->whereNull('usage_limit')->orWhereColumn('used_count', '<', 'usage_limit'))
            ->where('used_count', '<', Coupon::MAX_COUNT);
    }

    private function repeat(stdClass $previous, User $buyer, string $orderId, string $subtotal): string
    {
        if ((int) $previous->user_id !== $buyer->id || $previous->order_id !== $orderId
            || VoucherMoney::cents((string) $previous->order_subtotal) !== VoucherMoney::cents($subtotal)) {
            throw ValidationException::withMessages(['coupon' => 'Lượt sử dụng voucher không khớp với đơn hàng.']);
        }

        return VoucherMoney::decimal(VoucherMoney::cents((string) $previous->discount_amount));
    }

    private function unavailable(): never
    {
        throw ValidationException::withMessages(['coupon' => 'Voucher không khả dụng: kiểm tra cửa hàng, trạng thái, thời hạn, đơn tối thiểu và hạn mức.']);
    }
}
