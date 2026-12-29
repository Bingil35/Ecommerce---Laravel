<?php

namespace Tests\Feature\Checkout;

use App\Models\User;
use App\Services\FlashSales\Campaigns;
use App\Services\Orders\CustomerReviews;
use App\Services\Orders\OrderLifecycle;
use App\Services\Points\KalaPoints;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\Feature\Cart\Concerns\BuildsCart;
use Tests\TestCase;

class CommerceBenefitsIntegrationTest extends TestCase
{
    use BuildsCart, RefreshDatabase;

    public function test_main_checkout_receipt_and_moderation_share_flash_and_points_benefits(): void
    {
        [$buyer, $admin, $variant, $suborder] = $this->placeWithBenefits();
        foreach (['CONFIRMED', 'SHIPPING'] as $status) {
            app(OrderLifecycle::class)->transition($admin, $suborder, $status);
        }
        $this->assertDatabaseHas('inventories', ['variant_id' => $variant, 'quantity' => 10, 'reserved_quantity' => 1]);
        $this->actingAs($buyer)->postJson('/api/customer/orders/sub-orders/'.$suborder.'/confirm-received')->assertOk();
        $this->assertDatabaseHas('suborders', ['id' => $suborder, 'status' => 'DELIVERED']);
        $this->assertDatabaseHas('inventories', ['variant_id' => $variant, 'quantity' => 9, 'reserved_quantity' => 0, 'sold_quantity' => 1]);
        $this->assertSame(56, app(KalaPoints::class)->balance($buyer->id));
        $this->postJson('/api/customer/orders/sub-orders/'.$suborder.'/confirm-received')->assertUnprocessable();
        $this->assertSame(56, app(KalaPoints::class)->balance($buyer->id));
        $review = $this->postJson('/api/customer/reviews', ['suborderId' => $suborder, 'variantId' => $variant, 'rating' => 5, 'content' => 'Sản phẩm tốt.'])
            ->assertCreated()->json('data.id');
        $this->assertDatabaseHas('productreviews', ['id' => $review, 'status' => 'PENDING']);
        $this->assertSame(56, app(KalaPoints::class)->balance($buyer->id));
        app(CustomerReviews::class)->moderate($admin, $review, 'APPROVED', null);
        app(CustomerReviews::class)->moderate($admin, $review, 'APPROVED', null);
        $this->assertSame(66, app(KalaPoints::class)->balance($buyer->id));
        app(OrderLifecycle::class)->transition($admin, $suborder, 'RETURNED');
        $this->assertSame(100, app(KalaPoints::class)->balance($buyer->id));
        $this->assertDatabaseHas('flash_offers', ['allocated_quantity' => 1]);
    }

    public function test_main_cancellation_releases_flash_quota_points_and_voucher_once(): void
    {
        [$buyer, , $variant, $suborder] = $this->placeWithBenefits();
        $body = ['reason' => 'Không còn nhu cầu mua sản phẩm.'];
        $this->actingAs($buyer)->postJson('/api/customer/orders/sub-orders/'.$suborder.'/cancel', $body)->assertOk();
        $this->postJson('/api/customer/orders/sub-orders/'.$suborder.'/cancel', $body)->assertUnprocessable();
        $this->assertSame(100, app(KalaPoints::class)->balance($buyer->id));
        $this->assertDatabaseHas('flash_offers', ['allocated_quantity' => 0]);
        $this->assertDatabaseHas('inventories', ['variant_id' => $variant, 'quantity' => 10, 'reserved_quantity' => 0]);
        $this->assertDatabaseHas('coupons', ['code' => 'MERGE10', 'used_count' => 0]);
        $this->assertDatabaseCount('ordercancellationaudits', 1);
        $this->getJson('/api/customer/purchases/'.$suborder)->assertOk()->assertJsonPath('data.status', 'CANCELLED')->assertJsonPath('data.points_refunded', true);
    }

    /** @return array{User, User, string, string} */
    private function placeWithBenefits(): array
    {
        $buyer = $this->customer();
        $admin = User::factory()->create();
        $admin->assignRole('ADMIN');
        $shop = $this->openShop();
        $variant = $this->sellable($shop, 'merge-benefits');
        app(KalaPoints::class)->record($buyer->id, 100, 'TEST_CREDIT', 'opening', 'Opening');
        $campaigns = app(Campaigns::class);
        $campaign = $campaigns->save($admin, ['shopId' => $shop->id, 'name' => 'Integration', 'startAt' => now()->addMinute()->toISOString(), 'endAt' => now()->addHour()->toISOString(),
            'items' => [['variantId' => $variant, 'salePrice' => '80000.00', 'quota' => 2, 'perCustomerLimit' => 2]]]);
        $campaigns->decide($admin, $campaign, 'submit', 1, null);
        $this->travel(2)->minutes();
        $this->coupon($shop, 'MERGE10');
        $cart = $this->addToCart($buyer, $variant)->assertCreated()->json('data');
        $address = $this->insertRow('useraddresses', ['user_id' => $buyer->id, 'recipient_name' => 'Khách', 'recipient_phone' => '0901234567',
            'province_city' => 'Hà Nội', 'ward' => 'Phường Test', 'address_detail' => '123 Đường Test']);
        $input = ['items' => [$cart['shops'][0]['items'][0]['id']], 'coupons' => [$shop->id => 'MERGE10'], 'points' => 50];
        $this->postJson('/api/customer/checkout/preview', $input)->assertOk()->assertJsonPath('data.total', '65000.00')->assertJsonPath('data.pointsDiscount', '5000.00');
        $parent = $this->postJson('/api/customer/orders', $input + ['addressId' => $address, 'expectedTotal' => '65000.00'])->assertCreated()->json('data.orderId');
        $suborder = DB::table('suborders')->where('order_id', $parent)->value('id');
        $this->assertSame(50, app(KalaPoints::class)->balance($buyer->id));
        $this->assertDatabaseHas('flash_offers', ['allocated_quantity' => 1]);
        $this->getJson('/api/customer/purchases/'.$suborder)->assertOk()->assertJsonPath('data.total', '65000')->assertJsonPath('data.points_used', 50);
        $this->assertFalse(Schema::hasTable('order_lines'));

        return [$buyer, $admin, $variant, $suborder];
    }
}
