<?php

namespace Tests\Feature\FlashSales;

use App\Models\Shop;
use App\Models\User;
use App\Services\Catalog\ProductCatalog;
use App\Services\FlashSales\Campaigns;
use App\Services\Inventory\Stock;
use App\Services\Orders\Checkout;
use App\Services\Orders\OrderLifecycle;
use App\Services\Orders\OrderPricing;
use App\Services\Points\KalaPoints;
use App\Services\Vouchers\VoucherRedemption;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Tests\Feature\Orders\CheckoutTest;

class FlashCheckoutTest extends CheckoutTest
{
    public function test_sale_coupon_and_points_are_priced_server_side_and_snapshotted(): void
    {
        [$buyer, $variant, $input] = $this->fixture();
        [$offer] = $this->activate($variant);
        $shop = Shop::findOrFail(DB::table('flash_campaigns')->value('shop_id'));
        $coupon = $this->coupon($shop, 'FLASH10');
        app(KalaPoints::class)->record($buyer->id, 200, 'TEST_CREDIT', 'opening', 'Test');
        $input += ['points' => 140, 'couponIds' => [$shop->id => $coupon->id], 'price' => '1.00', 'quota' => 9999];
        $quote = $this->actingAs($buyer)->postJson('/api/customer/checkout/quote', $input)->assertOk()->json('data');
        $this->assertSame('56000.00', $quote['total']);
        $this->withHeader('Idempotency-Key', 'flash-price')->postJson('/api/customer/checkout', ['quoteId' => $quote['quoteId']])->assertCreated();
        $this->assertDatabaseHas('order_lines', ['unit_price' => 80000, 'original_price' => 100000]);
        $this->assertDatabaseHas('flash_offers', ['id' => $offer, 'allocated_quantity' => 1]);
        $this->assertDatabaseCount('flash_reservations', 1);
    }

    public function test_expired_or_changed_offer_does_not_silently_charge_regular_price(): void
    {
        [$buyer, $variant, $input] = $this->fixture();
        $this->activate($variant);
        DB::table('flash_campaigns')->update(['end_at' => now()->addMinute()]);
        $quote = $this->actingAs($buyer)->postJson('/api/customer/checkout/quote', $input)->assertOk()->json('data.quoteId');
        $this->travel(2)->minutes();
        $this->withHeader('Idempotency-Key', 'expired-sale')->postJson('/api/customer/checkout', ['quoteId' => $quote])->assertConflict();
        $this->assertDatabaseCount('orders', 0);
        $this->assertDatabaseHas('flash_offers', ['allocated_quantity' => 0]);
    }

    public function test_limit_is_cumulative_and_cancel_restores_quota_once(): void
    {
        [$buyer, $variant, $input] = $this->fixture();
        [$offer] = $this->activate($variant, 2, 1);
        $quote = $this->actingAs($buyer)->postJson('/api/customer/checkout/quote', $input)->assertOk()->json('data.quoteId');
        $this->withHeader('Idempotency-Key', 'limited-sale')->postJson('/api/customer/checkout', ['quoteId' => $quote])->assertCreated();
        $sub = DB::table('suborders')->first();
        $this->addToCart($buyer, $variant)->assertCreated();
        $input['itemIds'] = [DB::table('cartdetails')->value('id')];
        $this->postJson('/api/customer/checkout/quote', $input)->assertConflict();
        foreach ([1, 2] as $_) {
            $this->patchJson('/api/customer/orders/'.$sub->id, ['status' => 'CANCELLED'])->assertOk();
        }
        $this->assertDatabaseHas('flash_offers', ['id' => $offer, 'allocated_quantity' => 0]);
        $this->postJson('/api/customer/checkout/quote', $input)->assertOk();
    }

    public function test_campaign_boundaries_apply_without_waiting_for_scheduler(): void
    {
        [$buyer, $variant, $input] = $this->fixture();
        [, , $campaign] = $this->activate($variant);
        $row = DB::table('flash_campaigns')->where('id', $campaign)->first();
        $this->travelTo(CarbonImmutable::parse($row->start_at)->subSecond());
        $this->actingAs($buyer)->getJson('/api/public/flash-sales?when=upcoming')->assertJsonCount(1, 'data.campaigns.data');
        $this->postJson('/api/customer/checkout/quote', $input)->assertJsonPath('data.total', '100000.00');
        $this->travelTo(CarbonImmutable::parse($row->start_at));
        $quote = $this->postJson('/api/customer/checkout/quote', $input)->assertJsonPath('data.total', '80000.00')->json('data.quoteId');
        $this->travel(1)->minute();
        DB::table('product_variants')->where('id', $variant)->update(['price' => '70000.00']);
        $this->withHeader('Idempotency-Key', 'changed-offer')->postJson('/api/customer/checkout', ['quoteId' => $quote])->assertConflict();
        $this->assertDatabaseCount('orders', 0);
        $this->travelTo(CarbonImmutable::parse($row->end_at));
        $this->getJson('/api/public/flash-sales')->assertJsonCount(0, 'data.campaigns.data');
    }

    public function test_late_failure_rolls_back_order_inventory_quota_coupon_and_points(): void
    {
        [$buyer, $variant, $input] = $this->fixture();
        [$offer] = $this->activate($variant);
        $shop = Shop::findOrFail(DB::table('flash_campaigns')->value('shop_id'));
        $coupon = $this->coupon($shop, 'ROLLBACK10');
        app(KalaPoints::class)->record($buyer->id, 200, 'TEST_CREDIT', 'opening', 'Test');
        $input += ['points' => 140, 'couponIds' => [$shop->id => $coupon->id]];
        $quote = $this->actingAs($buyer)->postJson('/api/customer/checkout/quote', $input)->assertOk()->json('data.quoteId');
        $this->app->bind(Checkout::class, fn ($app) => new class($app->make(ProductCatalog::class), $app->make(Stock::class), $app->make(VoucherRedemption::class), $app->make(OrderPricing::class)) extends Checkout
        {
            protected function applyBenefits(User $buyer, string $suborder, array $shop): void
            {
                parent::applyBenefits($buyer, $suborder, $shop);
                throw new \RuntimeException('Intentional late checkout failure.');
            }
        });
        $this->withHeader('Idempotency-Key', 'rollback-all')->postJson('/api/customer/checkout', ['quoteId' => $quote])->assertStatus(500);
        $this->assertDatabaseCount('orders', 0);
        $this->assertDatabaseCount('order_lines', 0);
        $this->assertDatabaseCount('flash_reservations', 0);
        $this->assertDatabaseCount('couponredemtions', 0);
        $this->assertDatabaseCount('kala_transactions', 1);
        $this->assertSame(200, app(KalaPoints::class)->balance($buyer->id));
        $this->assertSame(0, $coupon->refresh()->used_count);
        $this->assertDatabaseHas('flash_offers', ['id' => $offer, 'allocated_quantity' => 0]);
        $this->assertDatabaseHas('inventories', ['variant_id' => $variant, 'reserved_quantity' => 0]);
        $this->assertDatabaseHas('cartdetails', ['id' => $input['itemIds'][0]]);
    }

    public function test_return_does_not_reopen_flash_quota(): void
    {
        [$buyer, $variant, $input] = $this->fixture();
        [$offer, $admin] = $this->activate($variant, 1, 1);
        $quote = $this->actingAs($buyer)->postJson('/api/customer/checkout/quote', $input)->json('data.quoteId');
        $this->withHeader('Idempotency-Key', 'returned-sale')->postJson('/api/customer/checkout', ['quoteId' => $quote])->assertCreated();
        $sub = DB::table('suborders')->first();
        foreach (['CONFIRMED', 'SHIPPING', 'COMPLETED', 'RETURNED', 'RETURNED'] as $status) {
            app(OrderLifecycle::class)->transition($admin, $sub->id, $status);
        }
        $this->assertDatabaseHas('flash_offers', ['id' => $offer, 'allocated_quantity' => 1]);
        $this->assertDatabaseHas('flash_reservations', ['offer_id' => $offer, 'released_at' => null]);
    }

    public function test_public_flash_hides_unapproved_or_invalid_products_and_updates_cart(): void
    {
        [$buyer, $variant] = $this->fixture();
        [$offer, , $campaign] = $this->activate($variant);
        $this->getJson('/api/public/flash-sales')->assertOk()->assertJsonCount(1, 'data.campaigns.data')->assertJsonPath('data.campaigns.data.0.items.0.salePrice', '80000.00');
        $this->actingAs($buyer)->getJson('/api/customer/cart')->assertJsonPath('data.shops.0.items.0.price', '80000.00')->assertJsonPath('data.shops.0.items.0.flashSale.remainingQuota', 10);
        DB::table('flash_campaigns')->where('id', $campaign)->update(['approval_status' => 'PENDING']);
        $this->getJson('/api/public/flash-sales')->assertJsonCount(0, 'data.campaigns.data');
        DB::table('flash_campaigns')->where('id', $campaign)->update(['approval_status' => 'APPROVED']);
        DB::table('product_variants')->where('id', $variant)->update(['price' => '70000.00']);
        $this->getJson('/api/public/flash-sales')->assertJsonCount(0, 'data.campaigns.data');
        $this->assertDatabaseHas('flash_offers', ['id' => $offer, 'allocated_quantity' => 0]);
    }

    /** @return array{string, User, string} */
    protected function activate(string $variant, int $quota = 10, int $limit = 2): array
    {
        $admin = User::factory()->create();
        $admin->assignRole('ADMIN');
        $shop = DB::table('products')->where('id', DB::table('product_variants')->where('id', $variant)->value('product_id'))->value('shop_id');
        $service = app(Campaigns::class);
        $campaign = $service->save($admin, ['shopId' => $shop, 'name' => 'Flash Sale Test', 'startAt' => now()->addMinute()->toISOString(), 'endAt' => now()->addHour()->toISOString(),
            'items' => [['variantId' => $variant, 'salePrice' => '80000.00', 'quota' => $quota, 'perCustomerLimit' => $limit]]]);
        $service->decide($admin, $campaign, 'submit', 1, null);
        $this->travel(2)->minutes();

        return [(string) DB::table('flash_offers')->where('campaign_id', $campaign)->value('id'), $admin, $campaign];
    }
}
