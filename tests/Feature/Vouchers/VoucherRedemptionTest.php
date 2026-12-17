<?php

namespace Tests\Feature\Vouchers;

use App\Enums\ShopStatus;
use App\Models\Coupon;
use App\Models\Shop;
use App\Models\User;
use App\Services\Vouchers\VoucherMoney;
use App\Services\Vouchers\VoucherRedemption;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class VoucherRedemptionTest extends TestCase
{
    use RefreshDatabase;

    private Coupon $coupon;

    private Shop $shop;

    private User $buyer;

    private VoucherRedemption $service;

    protected function setUp(): void
    {
        parent::setUp();
        $this->freezeTime();
        $this->shop = Shop::factory()->active()->create();
        $this->buyer = User::factory()->create();
        $this->service = app(VoucherRedemption::class);
        $this->coupon = Coupon::create([
            'shop_id' => $this->shop->id, 'scope' => 'SHOP', 'code' => 'SAVE10', 'discount_type' => 'PERCENTAGE',
            'discount_value' => 10, 'minimum_order' => '100.50', 'maximum_discount' => '50.25',
            'usage_limit' => 1, 'start_at' => now(), 'end_at' => now()->addDay(), 'status' => 'ACTIVE',
        ])->refresh();
    }

    private function redeem(?string $order = null, ?string $suborder = null, string $subtotal = '123.45'): string
    {
        return $this->service->redeemForCheckout($this->coupon->id, $this->shop->id, $this->buyer,
            $order ?? (string) Str::uuid(), $suborder ?? (string) Str::uuid(), $subtotal);
    }

    public function test_quotes_round_exactly_cap_discounts_and_do_not_consume_usage(): void
    {
        $this->assertSame('12.35', $this->service->quote($this->coupon->id, $this->shop->id, '123.45'));
        $this->assertSame('50.25', $this->service->quote($this->coupon->id, $this->shop->id, '1000'));
        $this->coupon->update(['discount_type' => 'FIXED_AMOUNT', 'discount_value' => 500, 'maximum_discount' => null]);
        $this->assertSame('123.45', $this->service->quote($this->coupon->id, $this->shop->id, '123.45'));
        $this->assertSame(0, $this->coupon->refresh()->used_count);
        $this->assertDatabaseCount('couponredemtions', 0);
        $this->assertSame('999999999999.99', VoucherMoney::decimal(VoucherMoney::cents('999999999999.99')));
        $this->coupon->update(['discount_type' => 'PERCENTAGE', 'discount_value' => 100]);
        $this->assertSame('999999999999.99', $this->service->quote($this->coupon->id, $this->shop->id, '999999999999.99'));
    }

    public function test_redeeming_last_slot_is_idempotent_and_preserves_original_discount_after_edit(): void
    {
        $order = (string) Str::uuid();
        $suborder = (string) Str::uuid();
        $this->assertSame('12.35', $this->redeem($order, $suborder));
        $this->coupon->update(['discount_value' => 50, 'status' => 'INACTIVE']);
        $this->assertSame('12.35', $this->redeem($order, $suborder));
        $this->assertSame(1, $this->coupon->refresh()->used_count);
        $this->assertDatabaseCount('couponredemtions', 1);
        $this->assertDatabaseHas('couponredemtions', ['coupon_id' => $this->coupon->id, 'user_id' => $this->buyer->id,
            'order_id' => $order, 'suborder_id' => $suborder, 'discount_amount' => '12.35', 'order_subtotal' => '123.45']);
        $this->expectException(ValidationException::class);
        $this->redeem();
    }

    public function test_retry_with_another_buyer_order_or_amount_is_rejected_without_changing_history(): void
    {
        $order = (string) Str::uuid();
        $suborder = (string) Str::uuid();
        $this->redeem($order, $suborder);
        $originalBuyer = $this->buyer;
        foreach (['buyer', 'order', 'amount'] as $mismatch) {
            $this->buyer = $mismatch === 'buyer' ? User::factory()->create() : $originalBuyer;
            try {
                $this->redeem($mismatch === 'order' ? (string) Str::uuid() : $order, $suborder, $mismatch === 'amount' ? '200.00' : '123.45');
                $this->fail('Mismatched redemption must be rejected.');
            } catch (ValidationException $e) {
                $this->assertArrayHasKey('coupon', $e->errors());
            }
        }
        $this->assertSame(1, $this->coupon->refresh()->used_count);
        $this->assertDatabaseCount('couponredemtions', 1);
    }

    public function test_outer_checkout_rollback_reverts_counter_and_history_then_slot_is_reusable(): void
    {
        try {
            DB::transaction(function (): void {
                $this->redeem();
                $this->redeem();
            });
            $this->fail('The second redemption must exceed the quota.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('coupon', $e->errors());
        }
        $this->assertSame(0, $this->coupon->refresh()->used_count);
        $this->assertDatabaseCount('couponredemtions', 0);
        $this->assertSame('12.35', $this->redeem());
    }

    public function test_account_deletion_keeps_voucher_history_without_blocking_deletion(): void
    {
        $this->redeem();
        $this->buyer->delete();
        $this->assertDatabaseMissing('users', ['id' => $this->buyer->id]);
        $this->assertDatabaseHas('couponredemtions', ['coupon_id' => $this->coupon->id, 'user_id' => null, 'discount_amount' => '12.35']);
        $this->assertSame(1, $this->coupon->refresh()->used_count);
    }

    #[DataProvider('unavailableCoupons')]
    public function test_ineligible_coupon_cannot_consume_quota(array $changes, string $subtotal = '123.45'): void
    {
        $changes = array_map(fn ($value) => match ($value) {
            'future' => now()->addMinute(), 'now' => now(), default => $value,
        }, $changes);
        $this->coupon->forceFill($changes)->save();
        $before = $this->coupon->used_count;
        try {
            $this->redeem(subtotal: $subtotal);
            $this->fail('Ineligible voucher must fail.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('coupon', $e->errors());
        }
        $this->assertSame($before, $this->coupon->refresh()->used_count);
        $this->assertDatabaseCount('couponredemtions', 0);
    }

    public static function unavailableCoupons(): array
    {
        return [
            [['status' => 'INACTIVE']], [['scope' => 'PLATFORM']], [['start_at' => 'future']], [['end_at' => 'now']],
            [['used_count' => 1]], [[], '100.49'], [[], '-1'], [[], '1.001'], [[], '1e6'], [[], '1000000000000'],
        ];
    }

    public function test_current_shop_owner_and_buyer_states_and_cross_shop_scope_are_enforced(): void
    {
        $other = Shop::factory()->active()->create();
        try {
            $this->service->quote($this->coupon->id, $other->id, '123.45');
            $this->fail('A voucher cannot apply to another shop.');
        } catch (ValidationException) {
            $this->assertSame(0, $this->coupon->refresh()->used_count);
        }
        foreach (['shop-paused', 'owner-locked', 'owner-unverified', 'buyer-locked', 'buyer-unverified'] as $state) {
            $this->shop->update(['status' => $state === 'shop-paused' ? ShopStatus::Paused : ShopStatus::Active]);
            $this->shop->owner->forceFill(['status' => $state === 'owner-locked' ? User::STATUS_SUSPENDED : User::STATUS_ACTIVE,
                'email_verified_at' => $state === 'owner-unverified' ? null : now()])->save();
            $this->buyer->forceFill(['status' => $state === 'buyer-locked' ? User::STATUS_BANNED : User::STATUS_ACTIVE,
                'email_verified_at' => $state === 'buyer-unverified' ? null : now()])->save();
            try {
                $this->redeem();
                $this->fail('Current account/shop state must be checked.');
            } catch (ValidationException) {
                $this->assertSame(0, $this->coupon->refresh()->used_count);
            }
        }
        $this->assertDatabaseCount('couponredemtions', 0);
    }

    public function test_unlimited_quota_optional_dates_and_minimum_boundary(): void
    {
        $this->coupon->update(['usage_limit' => null, 'start_at' => null, 'end_at' => null]);
        for ($i = 0; $i < 3; $i++) {
            $this->assertSame('10.05', $this->redeem(subtotal: '100.50'));
        }
        $this->assertSame(3, $this->coupon->refresh()->used_count);
        $this->assertDatabaseCount('couponredemtions', 3);
        $this->expectException(ValidationException::class);
        $this->redeem('invalid', 'invalid');
    }
}
