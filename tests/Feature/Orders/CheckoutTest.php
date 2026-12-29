<?php

namespace Tests\Feature\Orders;

use App\Models\Shop;
use App\Models\User;
use App\Services\Orders\CustomerReviews;
use App\Services\Orders\OrderLifecycle;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Feature\Cart\Concerns\BuildsCart;
use Tests\TestCase;

class CheckoutTest extends TestCase
{
    use BuildsCart, RefreshDatabase;

    public function test_successful_checkout_reduces_available_stock_then_shipping_and_return_adjust_physical_stock_once(): void
    {
        [$buyer, $variant, $input] = $this->fixture();
        $this->addToCart($buyer, $variant, 2)->assertCreated();
        $this->getJson('/api/public/products/checkout-product')->assertOk()->assertJsonPath('data.availableStock', 10);
        $quote = $this->postJson('/api/customer/checkout/quote', $input)->assertOk()->json('data.quoteId');
        $order = null;
        foreach ([1, 2] as $_) {
            $placed = $this->withHeader('Idempotency-Key', 'stock-lifecycle-checkout')
                ->postJson('/api/customer/checkout', ['quoteId' => $quote])->assertCreated()->json('data.orderId');
            $order ??= $placed;
            $this->assertSame($order, $placed);
            $this->assertDatabaseHas('inventories', ['variant_id' => $variant, 'quantity' => 10, 'reserved_quantity' => 3, 'sold_quantity' => 0]);
            $this->getJson('/api/public/products/checkout-product')->assertOk()->assertJsonPath('data.availableStock', 7);
        }
        $this->assertDatabaseCount('orders', 1);
        $this->assertDatabaseHas('orderdetails', ['variant_id' => $variant, 'quantity' => 3]);
        $suborder = DB::table('suborders')->where('order_id', $order)->value('id');
        $admin = User::factory()->create();
        $admin->assignRole('ADMIN');
        $this->actingAs($admin)->patchJson('/api/manage/orders/'.$suborder, ['status' => 'CONFIRMED'])->assertOk();
        foreach (['SHIPPING', 'COMPLETED'] as $status) {
            foreach ([1, 2] as $_) {
                $this->patchJson('/api/manage/orders/'.$suborder, ['status' => $status])->assertOk();
                $this->assertDatabaseHas('inventories', ['variant_id' => $variant, 'quantity' => $status === 'SHIPPING' ? 10 : 7, 'reserved_quantity' => $status === 'SHIPPING' ? 3 : 0, 'sold_quantity' => $status === 'SHIPPING' ? 0 : 3]);
                $this->getJson('/api/public/products/checkout-product')->assertOk()->assertJsonPath('data.availableStock', 7);
            }
        }
        foreach ([1, 2] as $_) {
            $this->patchJson('/api/manage/orders/'.$suborder, ['status' => 'RETURNED'])->assertOk();
            $this->assertDatabaseHas('inventories', ['variant_id' => $variant, 'quantity' => 10, 'reserved_quantity' => 0, 'sold_quantity' => 0]);
            $this->getJson('/api/public/products/checkout-product')->assertOk()->assertJsonPath('data.availableStock', 10);
        }
        $this->assertDatabaseCount('orderstatushistories', 5);
    }

    public function test_checkout_recalculates_prices_and_retries_without_duplicate_order_or_stock(): void
    {
        [$buyer, $variant, $input] = $this->fixture();
        $coupon = $this->coupon(Shop::findOrFail(DB::table('products')->where('id', DB::table('product_variants')->where('id', $variant)->value('product_id'))->value('shop_id')), 'ORDER10');
        $input['couponIds'] = [$coupon->shop_id => $coupon->id];
        $quote = $this->actingAs($buyer)->postJson('/api/customer/checkout/quote', $input + ['price' => '0.01'])->assertOk()->json('data');
        $this->assertSame('90000.00', $quote['total']);
        foreach ([1, 2] as $_) {
            $this->withHeader('Idempotency-Key', 'checkout-123')->postJson('/api/customer/checkout', ['quoteId' => $quote['quoteId']])->assertCreated();
        }
        $this->assertDatabaseCount('orders', 1);
        $this->assertSame(1, (int) DB::table('inventories')->where('variant_id', $variant)->value('reserved_quantity'));
        $this->assertSame(1, $coupon->refresh()->used_count);
        $this->withHeader('Idempotency-Key', 'checkout-123')->postJson('/api/customer/checkout', ['quoteId' => (string) Str::uuid()])->assertConflict();
    }

    public function test_changed_price_or_wrong_address_cannot_be_checked_out(): void
    {
        [$buyer, $variant, $input] = $this->fixture();
        $this->actingAs($this->customer())->postJson('/api/customer/checkout/quote', $input)->assertNotFound();
        $quote = $this->actingAs($buyer)->postJson('/api/customer/checkout/quote', $input)->assertOk()->json('data.quoteId');
        DB::table('product_variants')->where('id', $variant)->update(['price' => '200000.00']);
        $this->withHeader('Idempotency-Key', 'price-change')->postJson('/api/customer/checkout', ['quoteId' => $quote])->assertConflict();
        $this->assertDatabaseCount('orders', 0);
        $this->assertSame(0, (int) DB::table('inventories')->where('variant_id', $variant)->value('reserved_quantity'));
    }

    public function test_cancellation_releases_inventory_and_coupon_only_once(): void
    {
        [$buyer, $variant, $input] = $this->fixture();
        $quote = $this->actingAs($buyer)->postJson('/api/customer/checkout/quote', $input)->json('data.quoteId');
        $this->withHeader('Idempotency-Key', 'cancel-order')->postJson('/api/customer/checkout', ['quoteId' => $quote])->assertCreated();
        $sub = DB::table('suborders')->first();
        for ($i = 0; $i < 2; $i++) {
            $this->patchJson('/api/customer/purchases/'.$sub->id, ['status' => 'CANCELLED'])->assertOk();
        }
        $this->assertSame(0, (int) DB::table('inventories')->where('variant_id', $variant)->value('reserved_quantity'));
        $this->assertDatabaseHas('inventories', ['variant_id' => $variant, 'quantity' => 10, 'sold_quantity' => 0]);
        $this->getJson('/api/public/products/checkout-product')->assertOk()->assertJsonPath('data.availableStock', 10);
        $this->assertDatabaseCount('orderstatushistories', 2);
        $this->actingAs($this->customer())->patchJson('/api/customer/purchases/'.$sub->id, ['status' => 'CANCELLED'])->assertForbidden();
    }

    public function test_review_requires_completed_purchase_and_admin_approval(): void
    {
        [$buyer, $variant, $input] = $this->fixture();
        $quote = $this->actingAs($buyer)->postJson('/api/customer/checkout/quote', $input)->json('data.quoteId');
        $this->withHeader('Idempotency-Key', 'review-order')->postJson('/api/customer/checkout', ['quoteId' => $quote])->assertCreated();
        $sub = DB::table('suborders')->first();
        $product = DB::table('product_variants')->where('id', $variant)->value('product_id');
        $body = ['productId' => $product, 'rating' => 5, 'body' => 'Sản phẩm rất tốt'];
        $this->postJson('/api/customer/purchases/'.$sub->id.'/reviews', $body)->assertForbidden();
        $admin = User::factory()->create();
        $admin->assignRole('ADMIN');
        foreach (['CONFIRMED', 'SHIPPING', 'COMPLETED'] as $status) {
            app(OrderLifecycle::class)->transition($admin, $sub->id, $status);
        }
        $review = $this->postJson('/api/customer/purchases/'.$sub->id.'/reviews', $body)->assertCreated()->json('data.id');
        $this->postJson('/api/customer/purchases/'.$sub->id.'/reviews', $body)->assertConflict();
        $this->getJson('/api/public/products/'.$product.'/approved-reviews')->assertJsonCount(0, 'data.data');
        app(CustomerReviews::class)->moderate($admin, $review, 'APPROVED', null);
        $this->getJson('/api/public/products/'.$product.'/approved-reviews')->assertOk()->assertJsonCount(1, 'data.data');
        app(OrderLifecycle::class)->transition($admin, $sub->id, 'RETURNED');
        app(OrderLifecycle::class)->transition($admin, $sub->id, 'RETURNED');
        $this->assertSame(10, (int) DB::table('inventories')->where('variant_id', $variant)->value('quantity'));
        $this->assertSame(0, (int) DB::table('inventories')->where('variant_id', $variant)->value('sold_quantity'));
    }

    /** @return array{User, string, array<string, mixed>} */
    protected function fixture(): array
    {
        $buyer = $this->customer();
        $variant = $this->sellable($this->openShop(), 'checkout-product');
        $this->addToCart($buyer, $variant)->assertCreated();
        $address = (string) Str::uuid();
        DB::table('useraddresses')->insert(['id' => $address, 'user_id' => $buyer->id, 'recipient_name' => 'Khách', 'recipient_phone' => '0901234567', 'province_city' => 'Hồ Chí Minh', 'ward' => 'Phường', 'address_detail' => '123 Đường']);

        return [$buyer, $variant, ['addressId' => $address, 'itemIds' => [DB::table('cartdetails')->value('id')]]];
    }
}
