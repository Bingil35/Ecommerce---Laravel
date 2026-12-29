<?php

namespace Tests\Feature\Orders;

use App\Events\SuborderTransitioned;
use App\Models\Shop;
use App\Models\User;
use App\Services\Orders\CustomerReviews;
use App\Services\Orders\OrderLifecycle;
use App\Services\Points\KalaPoints;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

class KalaPointsTest extends CheckoutTest
{
    public function test_points_apply_after_coupon_and_cancel_returns_only_once(): void
    {
        [$buyer, $variant, $input] = $this->fixture();
        $points = app(KalaPoints::class);
        $points->record($buyer->id, 1000, 'TEST_CREDIT', 'opening', 'Test credit');
        $shop = Shop::findOrFail(DB::table('products')->where('id', DB::table('product_variants')->where('id', $variant)->value('product_id'))->value('shop_id'));
        $coupon = $this->coupon($shop, 'POINTS10');
        $input += ['points' => 180, 'couponIds' => [$shop->id => $coupon->id]];
        $quote = $this->actingAs($buyer)->postJson('/api/customer/checkout/quote', $input)->assertOk()->json('data');
        $this->assertSame('72000.00', $quote['total']);
        $this->withHeader('Idempotency-Key', 'points-apply')->postJson('/api/customer/checkout', ['quoteId' => $quote['quoteId']])->assertCreated();
        $this->assertSame(820, $points->balance($buyer->id));
        $sub = DB::table('suborders')->first();
        foreach ([1, 2] as $_) {
            $this->patchJson('/api/customer/purchases/'.$sub->id, ['status' => 'CANCELLED'])->assertOk();
        }
        $this->assertSame(1000, $points->balance($buyer->id));
        $this->assertSame(0, $coupon->refresh()->used_count);
        $this->assertDatabaseCount('kala_transactions', 3);
    }

    public function test_limit_balance_and_malformed_redemption_are_rejected(): void
    {
        [$buyer, , $input] = $this->fixture();
        $this->actingAs($buyer)->postJson('/api/customer/checkout/quote', $input + ['points' => 1])->assertUnprocessable();
        app(KalaPoints::class)->record($buyer->id, 1000, 'TEST_CREDIT', 'opening', 'Test credit');
        foreach ([201, -1, 1.5] as $invalid) {
            $this->postJson('/api/customer/checkout/quote', $input + ['points' => $invalid])->assertUnprocessable();
        }
        $this->postJson('/api/customer/checkout/quote', $input + ['points' => 200])->assertOk();
    }

    public function test_completion_review_and_return_rewards_are_idempotent_even_after_spending(): void
    {
        [$buyer, $variant, $input] = $this->fixture();
        $quote = $this->actingAs($buyer)->postJson('/api/customer/checkout/quote', $input)->json('data.quoteId');
        $this->withHeader('Idempotency-Key', 'earn-points')->postJson('/api/customer/checkout', ['quoteId' => $quote])->assertCreated();
        $admin = User::factory()->create();
        $admin->assignRole('ADMIN');
        $sub = DB::table('suborders')->first();
        $lifecycle = app(OrderLifecycle::class);
        $points = app(KalaPoints::class);
        $this->assertSame(0, $points->balance($buyer->id));
        foreach (['CONFIRMED', 'SHIPPING', 'COMPLETED', 'COMPLETED'] as $status) {
            $lifecycle->transition($admin, $sub->id, $status);
        }
        event(new SuborderTransitioned($sub->id, 'SHIPPING', 'COMPLETED'));
        $this->assertSame(10, $points->balance($buyer->id));
        $product = DB::table('product_variants')->where('id', $variant)->value('product_id');
        $review = app(CustomerReviews::class)->submit($buyer, $sub->id, $product, 5, 'Sản phẩm tốt');
        $this->assertSame(10, $points->balance($buyer->id));
        foreach ([1, 2] as $_) {
            app(CustomerReviews::class)->moderate($admin, $review, 'APPROVED', null);
        }
        $this->assertSame(20, $points->balance($buyer->id));
        $points->record($buyer->id, -20, 'REDEEM', 'another-order', 'Spent elsewhere');
        foreach ([1, 2] as $_) {
            $lifecycle->transition($admin, $sub->id, 'RETURNED');
        }
        $this->assertSame(-20, $points->balance($buyer->id));
        $this->getJson('/api/customer/kala-xu')->assertOk()->assertJsonPath('data.available', 0)->assertJsonCount(5, 'data.transactions.data');
    }

    public function test_ledger_cannot_be_updated_even_using_query_builder(): void
    {
        $buyer = $this->customer();
        app(KalaPoints::class)->record($buyer->id, 10, 'TEST_CREDIT', 'opening', 'Test');
        $this->expectException(QueryException::class);
        DB::table('kala_transactions')->update(['delta' => 999]);
    }

    public function test_ledger_cannot_be_deleted(): void
    {
        $buyer = $this->customer();
        app(KalaPoints::class)->record($buyer->id, 10, 'TEST_CREDIT', 'opening', 'Test');
        $this->expectException(QueryException::class);
        DB::table('kala_transactions')->delete();
    }

    public function test_account_deletion_preserves_ledger_and_other_users_cannot_see_it(): void
    {
        $buyer = $this->customer();
        app(KalaPoints::class)->record($buyer->id, 10, 'TEST_CREDIT', 'opening', 'Test');
        $this->actingAs($this->customer())->getJson('/api/customer/kala-xu')->assertJsonCount(0, 'data.transactions.data');
        $buyer->delete();
        $this->assertDatabaseCount('kala_transactions', 1);
        $this->assertDatabaseHas('kala_accounts', ['user_id' => null, 'balance' => 10]);
    }
}
