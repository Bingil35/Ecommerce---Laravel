<?php

namespace Tests\Feature\Vouchers;

use App\Models\Coupon;
use App\Models\Shop;
use App\Models\User;
use App\Services\Vouchers\VoucherRedemption;
use Illuminate\Foundation\Testing\DatabaseTruncation;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

class VoucherMySqlRetryTest extends TestCase
{
    use DatabaseTruncation;

    public function test_retry_reads_committed_redemption_after_checkout_opened_a_snapshot(): void
    {
        if (DB::connection()->getDriverName() !== 'mysql') {
            $this->markTestSkipped('Requires MySQL/InnoDB and two independent connections.');
        }

        $shop = Shop::factory()->active()->create();
        $buyer = User::factory()->create();
        $coupon = Coupon::create([
            'shop_id' => $shop->id, 'scope' => 'SHOP', 'code' => 'RETRY10',
            'discount_type' => 'PERCENTAGE', 'discount_value' => 10, 'usage_limit' => 1, 'status' => 'ACTIVE',
        ]);
        $order = (string) Str::uuid();
        $suborder = (string) Str::uuid();
        $redeem = fn () => app(VoucherRedemption::class)->redeemForCheckout(
            $coupon->id, $shop->id, $buyer, $order, $suborder, '100.00'
        );

        $default = DB::getDefaultConnection();
        config(['database.connections.retry' => config('database.connections.'.$default)]);
        $retry = DB::connection('retry');
        $retry->statement('SET TRANSACTION ISOLATION LEVEL REPEATABLE READ');
        $retry->beginTransaction();
        try {
            $history = $retry->table('couponredemtions')->where('coupon_id', $coupon->id);
            $this->assertSame(0, $history->count());
            $this->assertSame('10.00', $redeem());
            $this->assertSame(0, $history->count(), 'The original snapshot must still be stale.');

            DB::setDefaultConnection('retry');
            $this->assertSame('10.00', $redeem());
            $retry->commit();
        } finally {
            DB::setDefaultConnection($default);
            $retry->rollBack();
            DB::purge('retry');
        }

        $this->assertSame(1, $coupon->refresh()->used_count);
        $this->assertDatabaseCount('couponredemtions', 1);
    }
}
