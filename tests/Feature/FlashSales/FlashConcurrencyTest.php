<?php

namespace Tests\Feature\FlashSales;

use App\Models\User;
use App\Services\Cart\CustomerCart;
use App\Services\FlashSales\Campaigns;
use App\Services\Orders\Checkout;
use App\Services\Orders\CustomerReviews;
use App\Services\Orders\OrderLifecycle;
use App\Services\Points\KalaPoints;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Feature\Orders\PointsConcurrencyTest;

class FlashConcurrencyTest extends PointsConcurrencyTest
{
    public function test_competing_orders_cannot_exceed_flash_quota_and_loser_rolls_back_everything(): void
    {
        $this->assertRace(1, 10);
    }

    public function test_competing_orders_cannot_exceed_stock_even_with_larger_flash_quota(): void
    {
        $this->assertRace(10, 1);
    }

    private function assertRace(int $quota, int $stock): void
    {
        $this->withRaceDatabase(function (string $database) use ($quota, $stock): void {
            [$variant, $offer, $buyers] = $this->saleFixture($quota, $stock);
            $quotes = array_map(fn (User $buyer) => $this->quoteFor($buyer, $variant), $buyers);
            $outcomes = $this->race($database, [
                ['task' => 'checkout', 'user' => $buyers[0]->id, 'quote' => $quotes[0], 'key' => 'race-buyer-a'],
                ['task' => 'checkout', 'user' => $buyers[1]->id, 'quote' => $quotes[1], 'key' => 'race-buyer-b'],
            ]);
            $this->assertSame(['accepted', 'rejected'], $outcomes);
            $this->assertDatabaseCount('orders', 1);
            $this->assertDatabaseCount('flash_reservations', 1);
            $this->assertDatabaseCount('couponredemtions', 1);
            $this->assertSame(50, app(KalaPoints::class)->balance($buyers[0]->id) + app(KalaPoints::class)->balance($buyers[1]->id));
            $this->assertDatabaseHas('flash_offers', ['id' => $offer, 'allocated_quantity' => 1]);
            $this->assertDatabaseHas('inventories', ['variant_id' => $variant, 'reserved_quantity' => 1]);
        });
    }

    public function test_same_checkout_retried_simultaneously_allocates_and_spends_once(): void
    {
        $this->withRaceDatabase(function (string $database): void {
            [$variant, $offer, $buyers] = $this->saleFixture(1, 1);
            $quote = $this->quoteFor($buyers[0], $variant);
            $job = ['task' => 'checkout', 'user' => $buyers[0]->id, 'quote' => $quote, 'key' => 'same-checkout'];
            $this->assertSame(['accepted', 'accepted'], $this->race($database, [$job, $job]));
            $this->assertDatabaseCount('orders', 1);
            $this->assertDatabaseCount('flash_reservations', 1);
            $this->assertSame(0, app(KalaPoints::class)->balance($buyers[0]->id));
            $this->assertDatabaseHas('flash_offers', ['id' => $offer, 'allocated_quantity' => 1]);
        });
    }

    public function test_simultaneous_cancellation_releases_quota_stock_voucher_and_points_once(): void
    {
        $this->withRaceDatabase(function (string $database): void {
            [$variant, $offer, $buyers] = $this->saleFixture(1, 1);
            $quote = $this->quoteFor($buyers[0], $variant);
            app(Checkout::class)->place($buyers[0], $quote, 'cancel-concurrently');
            $suborder = DB::table('suborders')->value('id');
            $job = ['task' => 'cancel', 'user' => $buyers[0]->id, 'suborder' => $suborder];
            $this->assertSame(['accepted', 'accepted'], $this->race($database, [$job, $job]));
            $this->assertDatabaseHas('flash_offers', ['id' => $offer, 'allocated_quantity' => 0]);
            $this->assertDatabaseHas('inventories', ['variant_id' => $variant, 'reserved_quantity' => 0]);
            $this->assertSame(50, app(KalaPoints::class)->balance($buyers[0]->id));
            $this->assertSame(0, (int) DB::table('coupons')->value('used_count'));
            $this->assertDatabaseCount('kala_transactions', 4); // Two opening credits, one spend, one refund.
        });
    }

    public function test_overlapping_campaigns_cannot_be_approved_simultaneously(): void
    {
        $this->withRaceDatabase(function (string $database): void {
            $shop = $this->openShop();
            $variant = $this->sellable($shop, 'overlap-race');
            $admins = [User::factory()->create(), User::factory()->create()];
            foreach ($admins as $admin) {
                $admin->assignRole('ADMIN');
            }
            $data = ['shopId' => $shop->id, 'name' => 'Concurrent approval', 'startAt' => now()->addHour()->toISOString(), 'endAt' => now()->addHours(2)->toISOString(),
                'items' => [['variantId' => $variant, 'salePrice' => '80000.00', 'quota' => 10, 'perCustomerLimit' => 1]]];
            $campaigns = [app(Campaigns::class)->save($admins[0], $data), app(Campaigns::class)->save($admins[1], $data)];
            $this->assertSame(['accepted', 'rejected'], $this->race($database, [
                ['task' => 'approve', 'user' => $admins[0]->id, 'campaign' => $campaigns[0]],
                ['task' => 'approve', 'user' => $admins[1]->id, 'campaign' => $campaigns[1]],
            ]));
            $this->assertSame(1, DB::table('flash_campaigns')->where('approval_status', 'APPROVED')->count());
        });
    }

    public function test_concurrent_review_approvals_award_points_once(): void
    {
        $this->withRaceDatabase(function (string $database): void {
            [$variant, , $buyers] = $this->saleFixture(2, 2);
            $quote = $this->quoteFor($buyers[0], $variant);
            app(Checkout::class)->place($buyers[0], $quote, 'review-race');
            $suborder = DB::table('suborders')->value('id');
            $admins = [User::factory()->create(), User::factory()->create()];
            foreach ($admins as $admin) {
                $admin->assignRole('ADMIN');
            }
            foreach (['CONFIRMED', 'SHIPPING', 'COMPLETED'] as $status) {
                app(OrderLifecycle::class)->transition($admins[0], $suborder, $status);
            }
            $product = DB::table('product_variants')->where('id', $variant)->value('product_id');
            $review = app(CustomerReviews::class)->submit($buyers[0], $suborder, $product, 5, 'Đánh giá đồng thời');
            $this->assertSame(['accepted', 'accepted'], $this->race($database, [
                ['task' => 'review', 'user' => $admins[0]->id, 'review' => $review],
                ['task' => 'review', 'user' => $admins[1]->id, 'review' => $review],
            ]));
            $this->assertSame(16, app(KalaPoints::class)->balance($buyers[0]->id));
            $this->assertSame(1, DB::table('kala_transactions')->where('kind', 'REVIEW_REWARD')->count());
        });
    }

    public function test_concurrent_different_reviews_keep_rating_totals_and_rewards(): void
    {
        $this->withRaceDatabase(function (string $database): void {
            [$variant, , $buyers] = $this->saleFixture(2, 2);
            $admins = [User::factory()->create(), User::factory()->create()];
            foreach ($admins as $admin) {
                $admin->assignRole('ADMIN');
            }
            $product = DB::table('product_variants')->where('id', $variant)->value('product_id');
            $jobs = [];
            foreach ($buyers as $index => $buyer) {
                $quote = $this->quoteFor($buyer, $variant);
                $order = app(Checkout::class)->place($buyer, $quote, 'rating-race-'.$index);
                $suborder = DB::table('suborders')->where('order_id', $order['orderId'])->value('id');
                foreach (['CONFIRMED', 'SHIPPING', 'COMPLETED'] as $status) {
                    app(OrderLifecycle::class)->transition($admins[0], $suborder, $status);
                }
                $review = app(CustomerReviews::class)->submit($buyer, $suborder, $product, $index === 0 ? 5 : 3, 'Khách đã mua đánh giá');
                $jobs[] = ['task' => 'review', 'user' => $admins[$index]->id, 'review' => $review];
            }
            $this->assertSame(['accepted', 'accepted'], $this->race($database, $jobs));
            $this->assertDatabaseHas('products', ['id' => $product, 'rating_count' => 2, 'rating_average' => 4]);
            foreach ($buyers as $buyer) {
                $this->assertSame(16, app(KalaPoints::class)->balance($buyer->id));
            }
        });
    }

    /** @return array{string, string, list<User>} */
    private function saleFixture(int $quota, int $stock): array
    {
        $shop = $this->openShop();
        $variant = $this->sellable($shop, 'sale-race', '100000.00', $stock);
        $campaign = (string) Str::uuid();
        $offer = (string) Str::uuid();
        DB::table('flash_campaigns')->insert(['id' => $campaign, 'shop_id' => $shop->id, 'name' => 'Concurrent Sale', 'start_at' => now()->subHour(), 'end_at' => now()->addHour(),
            'approval_status' => 'APPROVED', 'state' => 'LIVE', 'created_at' => now(), 'updated_at' => now()]);
        DB::table('flash_offers')->insert(['id' => $offer, 'campaign_id' => $campaign, 'variant_id' => $variant, 'sale_price' => '80000.00', 'quota' => $quota, 'per_customer_limit' => 1]);
        $this->coupon($shop, 'RACE10');
        $buyers = [$this->customer(), $this->customer()];
        foreach ($buyers as $buyer) {
            app(KalaPoints::class)->record($buyer->id, 50, 'TEST_CREDIT', 'opening', 'Test');
        }

        return [$variant, $offer, $buyers];
    }

    private function quoteFor(User $buyer, string $variant): string
    {
        $cart = app(CustomerCart::class)->add($buyer, $variant, 1);
        $address = (string) Str::uuid();
        DB::table('useraddresses')->insert(['id' => $address, 'user_id' => $buyer->id, 'recipient_name' => 'Khách', 'recipient_phone' => '0901234567',
            'province_city' => 'Hồ Chí Minh', 'ward' => 'Phường', 'address_detail' => '123 Đường']);
        $shop = $cart['shops'][0]['shop']['id'];
        $quote = app(Checkout::class)->quote($buyer, ['addressId' => $address, 'itemIds' => [$cart['shops'][0]['items'][0]['id']],
            'points' => 50, 'couponIds' => [$shop => DB::table('coupons')->where('shop_id', $shop)->value('id')]]);

        return $quote['quoteId'];
    }
}
