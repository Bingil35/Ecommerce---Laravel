<?php

namespace Tests\Feature\Admin;

use App\Models\Coupon;
use App\Models\Shop;
use App\Models\User;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PlatformVoucherTest extends TestCase
{
    use RefreshDatabase;

    private const ROOT = '/api/admin/coupons';

    private const REVIEWS = '/api/admin/coupon-restrictions';

    private function admin(): User
    {
        $admin = User::factory()->create();
        $admin->assignRole('ADMIN');
        $this->actingAs($admin);

        return $admin;
    }

    public function test_platform_scope_is_server_controlled_and_changes_are_audited(): void
    {
        $admin = $this->admin();
        $shop = Shop::factory()->active()->create();
        $shopCoupon = Coupon::create(['shop_id' => $shop->id, 'scope' => 'SHOP', 'code' => 'SHOP10', 'discount_type' => 'PERCENTAGE', 'discount_value' => 10, 'status' => 'ACTIVE']);
        $data = ['scope' => 'SHOP', 'shopId' => $shop->id, 'code' => 'sale10', 'discountType' => 'PERCENTAGE', 'discountValue' => 10, 'minimumOrder' => '1000', 'maximumDiscount' => '500', 'usageLimit' => 2, 'status' => 'ACTIVE', 'startAt' => '2026-01-01T12:00:15Z', 'endAt' => '2027-01-01T12:00:15Z'];
        $this->postJson(self::ROOT, ['discountValue' => 101] + $data)->assertUnprocessable();
        $this->postJson(self::ROOT, ['endAt' => $data['startAt']] + $data)->assertUnprocessable();
        $id = $this->postJson(self::ROOT, $data)->assertCreated()->assertJsonPath('data.scope', 'PLATFORM')->assertJsonPath('data.shopId', null)->json('data.id');
        $this->getJson(self::ROOT)->assertOk()->assertJsonCount(1, 'data.data');
        $this->getJson(self::ROOT.'?search=SHOP10')->assertJsonCount(0, 'data.data');
        $this->putJson(self::ROOT.'/'.$shopCoupon->id, ['revision' => 1] + $data)->assertNotFound();
        $this->deleteJson(self::ROOT.'/'.$shopCoupon->id, ['revision' => 1])->assertNotFound();
        $this->putJson(self::ROOT.'/'.$id, ['revision' => 1, 'discountValue' => 20] + $data)->assertOk()->assertJsonPath('data.revision', 2);
        $this->deleteJson(self::ROOT.'/'.$id, ['revision' => 1])->assertUnprocessable();
        $this->deleteJson(self::ROOT.'/'.$id, ['revision' => 2])->assertOk()->assertJsonPath('data.status', 'INACTIVE');
        $this->assertDatabaseCount('platform_coupon_audits', 3);
        $this->assertDatabaseHas('platform_coupon_audits', ['coupon_id' => $id, 'admin_id' => $admin->id, 'revision' => 3]);
    }

    public function test_codes_are_unique_per_issuer_in_api_and_database(): void
    {
        $admin = $this->admin();
        $data = ['code' => 'sale10', 'discountType' => 'PERCENTAGE', 'discountValue' => 10, 'status' => 'ACTIVE',
            'startAt' => now()->subDay()->toIso8601String(), 'endAt' => now()->addDay()->toIso8601String()];
        foreach (range(1, 2) as $index) {
            $owner = User::factory()->create();
            $owner->assignRole('SHOP_OWNER');
            Shop::factory()->active()->create(['owner_user_id' => $owner->id]);
            $this->actingAs($owner)->postJson('/api/shop-owner/coupons', $data)->assertCreated();
            $this->postJson('/api/shop-owner/coupons', $data)->assertUnprocessable()->assertJsonValidationErrors('code');
            if ($index === 1) {
                $this->actingAs($admin)->postJson(self::ROOT, $data)->assertCreated();
                $this->postJson(self::ROOT, $data)->assertUnprocessable()->assertJsonValidationErrors('code');
            }
        }
        $this->assertDatabaseCount('coupons', 3);
        $this->expectException(UniqueConstraintViolationException::class);
        Coupon::create(['scope' => 'PLATFORM', 'code' => 'SALE10', 'discount_type' => 'PERCENTAGE', 'discount_value' => 5]);
    }

    public function test_admin_restricts_customers_only_and_preserves_each_review(): void
    {
        $buyer = User::factory()->create();
        $buyer->assignRole('CUSTOMER');
        $data = ['email' => $buyer->email, 'reason' => 'Repeated abuse'];
        $this->actingAs($buyer)->postJson(self::REVIEWS, $data)->assertForbidden();
        $admin = $this->admin();
        $this->postJson(self::REVIEWS, ['email' => $admin->email] + $data)->assertJsonValidationErrors('email');
        $this->postJson(self::REVIEWS, ['reason' => '  '] + $data)->assertJsonValidationErrors('reason');
        $this->postJson(self::REVIEWS, $data)->assertOk();
        $this->postJson(self::REVIEWS, ['reason' => 'Overwrite'] + $data)->assertJsonValidationErrors('email');
        $this->assertTrue($buyer->refresh()->coupon_restricted);
        $this->putJson(self::REVIEWS.'/'.$buyer->id.'/release')->assertOk();
        $this->assertDatabaseHas('coupon_restriction_audits', ['user_id' => $buyer->id, 'reason' => 'Repeated abuse', 'restricted_by' => $admin->id]);
        $this->postJson(self::REVIEWS, ['reason' => 'New case'] + $data)->assertOk();
        $this->assertDatabaseHas('users', ['id' => $buyer->id, 'coupon_restriction_reason' => 'New case', 'coupon_restriction_reviewed_at' => null]);
    }

    public function test_only_admin_can_release_and_history_survives_release(): void
    {
        $buyer = User::factory()->create(['coupon_restricted' => true, 'coupon_restriction_reason' => 'Repeated abuse', 'coupon_restricted_at' => now()]);
        $buyer->assignRole('SHOP_OWNER');
        $url = self::REVIEWS.'/'.$buyer->id.'/release';
        $this->actingAs($buyer);
        foreach ([self::ROOT, self::REVIEWS, self::REVIEWS.'/audits'] as $path) {
            $this->getJson($path)->assertForbidden();
        }
        $this->postJson(self::ROOT, [])->assertForbidden();
        $this->putJson($url)->assertForbidden();
        $admin = $this->admin();
        $this->getJson(self::REVIEWS)->assertJsonPath('data.data.0.reason', 'Repeated abuse');
        $this->putJson($url)->assertOk();
        $this->assertFalse($buyer->refresh()->coupon_restricted);
        $this->putJson($url)->assertUnprocessable();
        $this->getJson(self::REVIEWS)->assertJsonCount(0, 'data.data');
        $this->getJson(self::REVIEWS.'/audits?userId='.$buyer->id)->assertJsonCount(1, 'data.data')->assertJsonPath('data.data.0.reviewed_by', $admin->id)->assertJsonPath('data.data.0.reason', 'Repeated abuse');
    }
}
