<?php

namespace Tests\Feature\ShopFollow;

use App\Enums\ShopStatus;
use App\Models\Shop;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/**
 * API theo dõi cửa hàng (SCRUM-86/87): /api/customer/shops/{shop}/follow, follow-status và followed-shops.
 * shops.followers_count phải luôn bằng số dòng shopfollowers của shop.
 */
class ShopFollowApiTest extends TestCase
{
    use RefreshDatabase;

    public function test_repeated_follow_and_unfollow_keep_the_followers_count_right(): void
    {
        $shop = Shop::factory()->active()->create();
        $user = $this->customer();

        $this->follow($user, $shop)->assertCreated()
            ->assertJsonPath('data', ['shopId' => $shop->id, 'following' => true]);
        $this->follow($user, $shop)->assertOk()->assertJsonPath('data.following', true);
        $this->assertFollowers($shop, 1);
        $this->actingAs($user)->getJson("/api/customer/shops/{$shop->id}/follow-status")
            ->assertOk()->assertJsonPath('data.following', true);

        $this->unfollow($user, $shop)->assertNoContent();
        $this->unfollow($user, $shop)->assertNoContent();
        $this->assertFollowers($shop, 0);
        $this->actingAs($user)->getJson("/api/customer/shops/{$shop->id}/follow-status")
            ->assertOk()->assertJsonPath('data.following', false);

        $this->follow($user, $shop)->assertCreated();
        $this->follow($this->customer(), $shop)->assertCreated();
        $this->assertFollowers($shop, 2);
    }

    public function test_the_shop_id_is_matched_case_insensitively(): void
    {
        $shop = Shop::factory()->active()->create();
        $user = $this->customer();

        $this->actingAs($user)->putJson('/api/customer/shops/'.strtoupper($shop->id).'/follow')->assertCreated()
            ->assertJsonPath('data.shopId', $shop->id);
        $this->actingAs($user)->deleteJson('/api/customer/shops/'.strtoupper($shop->id).'/follow')->assertNoContent();
        $this->assertFollowers($shop, 0);
    }

    public function test_a_closed_shop_leaves_the_list_but_can_still_be_unfollowed(): void
    {
        $open = Shop::factory()->active()->create();
        $closing = Shop::factory()->active()->create();
        $user = $this->customer();
        $this->follow($user, $open)->assertCreated();
        $this->follow($user, $closing)->assertCreated();

        $closing->forceFill(['status' => ShopStatus::Closed])->save();

        $this->actingAs($user)->getJson('/api/customer/followed-shops')->assertOk()
            ->assertJsonPath('data.items.*.id', [$open->id])
            ->assertJsonPath('data.pagination.total', 1);
        $this->follow($user, $closing)->assertNotFound();
        $this->actingAs($user)->getJson("/api/customer/shops/{$closing->id}/follow-status")->assertNotFound();
        $this->assertFollowers($closing, 1);

        $this->unfollow($user, $closing)->assertNoContent();
        $this->assertFollowers($closing, 0);
        $this->assertFollowers($open, 1);
    }

    public function test_a_shop_whose_owner_is_inactive_is_hidden_too(): void
    {
        $shop = Shop::factory()->active()->create();
        $user = $this->customer();
        $this->follow($user, $shop)->assertCreated();

        $shop->owner->forceFill(['status' => User::STATUS_SUSPENDED])->save();

        $this->actingAs($user)->getJson('/api/customer/followed-shops')->assertOk()
            ->assertJsonPath('data.items', [])->assertJsonPath('data.pagination.total', 0);
        $this->unfollow($user, $shop)->assertNoContent();
        $this->assertFollowers($shop, 0);
    }

    public function test_the_list_is_newest_first_and_paginated(): void
    {
        $user = $this->customer();
        $shops = Shop::factory()->active()->count(3)->create();
        foreach ($shops as $i => $shop) {
            $this->travelTo(now()->addMinutes($i + 1));
            $this->follow($user, $shop)->assertCreated();
        }

        $this->actingAs($user)->getJson('/api/customer/followed-shops?perPage=2')->assertOk()
            ->assertJsonPath('data.items.*.id', [$shops[2]->id, $shops[1]->id])
            ->assertJsonPath('data.pagination', ['page' => 1, 'perPage' => 2, 'total' => 3, 'lastPage' => 2]);
        $this->actingAs($user)->getJson('/api/customer/followed-shops?perPage=2&page=2')->assertOk()
            ->assertJsonPath('data.items.*.id', [$shops[0]->id]);
        $this->actingAs($user)->getJson('/api/customer/followed-shops?perPage=51')->assertUnprocessable()
            ->assertJsonValidationErrors('perPage');
    }

    public function test_an_owner_cannot_follow_their_own_shop(): void
    {
        $owner = $this->customer();
        $shop = Shop::factory()->active()->for($owner, 'owner')->create();

        $this->follow($owner, $shop)->assertUnprocessable()->assertJsonValidationErrors('shopId');
        $this->assertFollowers($shop, 0);
    }

    public function test_deleting_an_account_lowers_the_count_of_every_shop_it_followed(): void
    {
        $first = Shop::factory()->active()->create();
        $second = Shop::factory()->active()->create();
        $leaving = $this->customer();
        $staying = $this->customer();
        foreach ([$first, $second] as $shop) {
            $this->follow($leaving, $shop)->assertCreated();
        }
        $this->follow($staying, $first)->assertCreated();
        $second->forceFill(['status' => ShopStatus::Closed])->save(); // Shop đã đóng vẫn được trừ.

        $this->actingAs($leaving)->delete(route('profile.destroy'), ['password' => 'password'])
            ->assertRedirect(route('home'));

        $this->assertDatabaseMissing('users', ['id' => $leaving->id]);
        $this->assertFollowers($first, 1);
        $this->assertFollowers($second, 0);
        $this->assertDatabaseHas('shopfollowers', ['shop_id' => $first->id, 'user_id' => $staying->id]);
    }

    public function test_deleting_a_shop_owner_account_keeps_the_counts_right(): void
    {
        $owner = $this->customer();
        $own = Shop::factory()->active()->for($owner, 'owner')->create();
        $followed = Shop::factory()->active()->create();
        $fan = $this->customer();
        $this->follow($fan, $own)->assertCreated();
        $this->follow($owner, $followed)->assertCreated();

        $this->actingAs($owner)->delete(route('profile.destroy'), ['password' => 'password'])
            ->assertRedirect(route('home'));

        $this->assertFollowers($followed, 0);
        $this->assertFollowers($own, 1); // Shop bị đóng nhưng lượt theo dõi của người khác vẫn còn.
    }

    public function test_endpoints_require_a_signed_in_customer(): void
    {
        $shop = Shop::factory()->active()->create();

        $this->putJson("/api/customer/shops/{$shop->id}/follow")->assertUnauthorized();
        $this->getJson('/api/customer/followed-shops')->assertUnauthorized();
        $this->actingAs(User::factory()->create())->putJson("/api/customer/shops/{$shop->id}/follow")->assertForbidden();
        $this->actingAs($this->customer())->putJson('/api/customer/shops/not-a-uuid/follow')->assertNotFound();
        $this->assertFollowers($shop, 0);
    }

    private function customer(): User
    {
        $user = User::factory()->create();
        $user->assignRole('CUSTOMER');

        return $user;
    }

    private function follow(User $user, Shop $shop): TestResponse
    {
        return $this->actingAs($user)->putJson("/api/customer/shops/{$shop->id}/follow");
    }

    private function unfollow(User $user, Shop $shop): TestResponse
    {
        return $this->actingAs($user)->deleteJson("/api/customer/shops/{$shop->id}/follow");
    }

    /** followers_count bằng số cho trước và bằng số dòng shopfollowers thật của shop. */
    private function assertFollowers(Shop $shop, int $expected): void
    {
        $this->assertSame($expected, (int) DB::table('shops')->where('id', $shop->id)->value('followers_count'));
        $this->assertSame($expected, DB::table('shopfollowers')->where('shop_id', $shop->id)->count());
    }
}
