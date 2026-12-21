<?php

namespace Tests\Feature\RecentlyViewed;

use App\Models\User;
use App\Services\RecentlyViewed\RecentlyViewedProducts;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Tests\Feature\Public\Concerns\BuildsPublicCatalog;
use Tests\TestCase;

/**
 * Thứ tự "xem gần nhất" phải theo lượt xem mới nhất cả khi nhiều lượt xem rơi vào cùng một mili giây
 * (viewed_at trùng nhau): xem lại một sản phẩm đưa nó lên đầu, và cắt lịch sử bỏ đúng mục xem lâu nhất.
 */
class RecentlyViewedOrderingTest extends TestCase
{
    use BuildsPublicCatalog, RefreshDatabase;

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_a_repeat_view_in_the_same_millisecond_moves_the_product_to_the_top(): void
    {
        $shop = $this->openShop();
        $a = $this->product($shop, 'product-a');
        $b = $this->product($shop, 'product-b');
        $user = User::factory()->create();
        $history = app(RecentlyViewedProducts::class);

        Carbon::setTestNow('2026-12-21 10:00:00.123');
        $history->record($user, $a);
        $history->record($user, $b);
        $history->record($user, $a);

        $this->assertSame([$a, $b], array_column($history->list($user, 20), 'id'));
    }

    public function test_trimming_drops_the_least_recent_view_when_views_share_a_millisecond(): void
    {
        $shop = $this->openShop();
        $products = [];
        foreach (range(1, RecentlyViewedProducts::MAX_ITEMS + 1) as $i) {
            $products[$i] = $this->product($shop, "product-$i");
        }
        $user = User::factory()->create();
        $history = app(RecentlyViewedProducts::class);

        Carbon::setTestNow('2026-12-21 10:00:00.123');
        foreach (range(1, RecentlyViewedProducts::MAX_ITEMS) as $i) {
            $history->record($user, $products[$i]);
        }
        $history->record($user, $products[1]); // Xem lại: product-2 giờ là mục xem lâu nhất.
        $history->record($user, $products[RecentlyViewedProducts::MAX_ITEMS + 1]);

        $kept = DB::table('recentlyviewedproduct')->where('user_id', $user->id)->pluck('product_id')->all();
        $this->assertCount(RecentlyViewedProducts::MAX_ITEMS, $kept);
        $this->assertContains($products[1], $kept);
        $this->assertNotContains($products[2], $kept);

        $listed = array_column($history->list($user, RecentlyViewedProducts::MAX_LIMIT), 'id');
        $this->assertSame([$products[RecentlyViewedProducts::MAX_ITEMS + 1], $products[1], $products[RecentlyViewedProducts::MAX_ITEMS]],
            array_slice($listed, 0, 3));
        $this->assertSame($products[3], end($listed));
    }
}
