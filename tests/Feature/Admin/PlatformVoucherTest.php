<?php

namespace Tests\Feature\Admin;

use App\Models\Coupon;
use App\Models\Shop;
use App\Models\User;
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
