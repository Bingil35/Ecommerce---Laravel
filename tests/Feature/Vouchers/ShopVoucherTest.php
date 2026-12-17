<?php

namespace Tests\Feature\Vouchers;

use App\Enums\ShopStatus;
use App\Models\Coupon;
use App\Models\Shop;
use App\Models\User;
use App\Services\Vouchers\ShopVouchers;
use App\Services\Vouchers\VoucherRedemption;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class ShopVoucherTest extends TestCase
{
    use RefreshDatabase;

    private const ROOT = '/api/shop-owner/coupons';

    private User $owner;

    private Shop $shop;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        config(['inertia.ssr.enabled' => false]);
        $this->owner = User::factory()->create();
        $this->owner->assignRole('SHOP_OWNER');
        $this->shop = Shop::factory()->active()->create(['owner_user_id' => $this->owner->id]);
        $this->actingAs($this->owner);
    }

    private function input(array $overrides = []): array
    {
        return array_replace([
            'code' => 'SHOP10', 'discountType' => 'PERCENTAGE', 'discountValue' => 10,
            'minimumOrder' => '100000.50', 'maximumDiscount' => '30000.25', 'usageLimit' => 10,
            'startAt' => now()->subDay()->toIso8601String(), 'endAt' => now()->addDay()->toIso8601String(),
            'status' => 'ACTIVE',
        ], $overrides);
    }

    private function create(array $input = []): string
    {
        return $this->postJson(self::ROOT, $this->input($input))->assertCreated()->json('data.id');
    }

    public function test_owner_can_create_read_edit_and_soft_disable_using_web_or_json(): void
    {
        $this->get('/shop-owner/coupons')->assertInertia(fn (Assert $page) => $page->component('shop-owner/vouchers')
            ->has('coupons.data', 0)->where('canManage', true)->where('shop.name', $this->shop->shop_name));
        $id = $this->create(['code' => ' shop10 ', 'shopId' => 'forged', 'scope' => 'PLATFORM', 'usedCount' => 999, 'revision' => 99]);
        $this->assertDatabaseHas('coupons', ['id' => $id, 'code' => 'SHOP10', 'shop_id' => $this->shop->id, 'scope' => 'SHOP', 'used_count' => 0, 'revision' => 1]);
        $this->getJson(self::ROOT)->assertOk()->assertJsonPath('data.data.0.minimumOrder', '100000.50')
            ->assertJsonPath('data.data.0.state', 'ACTIVE')->assertJsonPath('data.data.0.usedCount', 0);
        $this->putJson(self::ROOT.'/'.$id, $this->input([
            'revision' => 1, 'code' => 'FIXED20', 'discountType' => 'FIXED_AMOUNT', 'discountValue' => 20000,
            'minimumOrder' => null, 'maximumDiscount' => null, 'usageLimit' => null, 'startAt' => null, 'endAt' => null,
        ]))->assertOk()->assertJsonPath('data.revision', 2)->assertJsonPath('data.discountType', 'FIXED_AMOUNT');
        $this->deleteJson(self::ROOT.'/'.$id, ['revision' => 2])->assertOk()->assertJsonPath('data.status', 'INACTIVE')->assertJsonPath('data.revision', 3);
        $this->deleteJson(self::ROOT.'/'.$id, ['revision' => 2])->assertOk()->assertJsonPath('data.revision', 3);
        $this->assertDatabaseCount('coupons', 1);
        $this->from('/shop-owner/coupons')->post('/shop-owner/coupons', $this->input(['code' => 'WEB10']))->assertRedirect('/shop-owner/coupons')->assertSessionHasNoErrors();
    }

    public function test_stale_edits_or_disables_do_not_overwrite_current_data(): void
    {
        $id = $this->create();
        $this->putJson(self::ROOT.'/'.$id, $this->input(['revision' => 1, 'discountValue' => 15]))->assertOk();
        $this->putJson(self::ROOT.'/'.$id, $this->input(['revision' => 1, 'discountValue' => 50]))
            ->assertUnprocessable()->assertJsonValidationErrors('coupon');
        $this->deleteJson(self::ROOT.'/'.$id, ['revision' => 1])->assertUnprocessable()->assertJsonValidationErrors('coupon');
        $this->assertDatabaseHas('coupons', ['id' => $id, 'discount_value' => 15, 'status' => 'ACTIVE', 'revision' => 2]);
    }

    public function test_usage_counters_are_not_client_editable_and_limits_cannot_be_reduced_below_usage(): void
    {
        $id = $this->create();
        DB::table('coupons')->where('id', $id)->update(['used_count' => 3]);
        $this->putJson(self::ROOT.'/'.$id, $this->input(['revision' => 1, 'usageLimit' => 2, 'usedCount' => 0]))
            ->assertUnprocessable()->assertJsonValidationErrors('usageLimit');
        $this->putJson(self::ROOT.'/'.$id, $this->input(['revision' => 1, 'usageLimit' => 3, 'usedCount' => 0]))
            ->assertOk()->assertJsonPath('data.usedCount', 3)->assertJsonPath('data.state', 'EXHAUSTED');
        $this->deleteJson(self::ROOT.'/'.$id, ['revision' => 2])->assertOk();
        $this->assertDatabaseHas('coupons', ['id' => $id, 'used_count' => 3, 'status' => 'INACTIVE']);
    }

    public function test_api_returns_json_without_accept_header_and_does_not_leak_server_errors(): void
    {
        app()->setLocale('en');
        $this->get(self::ROOT)->assertOk()->assertJsonPath('success', true)->assertJsonCount(0, 'data.data');
        $this->app->bind(ShopVouchers::class, fn () => throw new \RuntimeException('SQLSTATE confidential internal detail'));
        $this->getJson(self::ROOT)->assertStatus(500)->assertExactJson(['success' => false, 'message' => 'Không thể xử lý yêu cầu. Vui lòng thử lại sau.']);
    }

    public function test_disabling_used_voucher_preserves_its_redemption_history(): void
    {
        $id = $this->create();
        app(VoucherRedemption::class)->redeemForCheckout($id, $this->shop->id,
            User::factory()->create(), (string) Str::uuid(), (string) Str::uuid(), '200000.00');
        $history = DB::table('couponredemtions')->get()->toJson();
        $this->deleteJson(self::ROOT.'/'.$id, ['revision' => 1])->assertOk()->assertJsonPath('data.usedCount', 1);
        $this->assertSame($history, DB::table('couponredemtions')->get()->toJson());
    }

    public function test_cross_shop_and_platform_vouchers_cannot_be_read_modified_or_disabled_even_by_admin(): void
    {
        $id = $this->create();
        $foreign = User::factory()->create();
        $foreign->assignRole('SHOP_OWNER');
        $foreign->assignRole('ADMIN');
        Shop::factory()->active()->create(['owner_user_id' => $foreign->id]);
        $snapshot = Coupon::findOrFail($id)->getAttributes();
        $this->actingAs($foreign)->getJson(self::ROOT)->assertJsonCount(0, 'data.data');
        $this->putJson(self::ROOT.'/'.$id, $this->input(['revision' => 1]))->assertNotFound();
        $this->deleteJson(self::ROOT.'/'.$id, ['revision' => 1])->assertNotFound();
        $this->assertSame($snapshot, Coupon::findOrFail($id)->getAttributes());
        DB::table('coupons')->where('id', $id)->update(['scope' => 'PLATFORM']);
        $this->actingAs($this->owner)->getJson(self::ROOT)->assertJsonCount(0, 'data.data');
        $this->putJson(self::ROOT.'/'.$id, $this->input(['revision' => 1]))->assertNotFound();
        $this->deleteJson(self::ROOT.'/'.$id, ['revision' => 1])->assertNotFound();
    }

    public function test_authentication_email_status_role_and_shop_are_required(): void
    {
        auth()->forgetGuards();
        $this->getJson(self::ROOT)->assertUnauthorized();
        $this->get('/shop-owner/coupons')->assertRedirect('/login');
        $customer = User::factory()->create();
        $this->actingAs($customer)->getJson(self::ROOT)->assertForbidden();
        $customer->assignRole('ADMIN');
        $this->getJson(self::ROOT)->assertForbidden();
        $this->actingAs($this->owner);
        $this->owner->forceFill(['email_verified_at' => null])->save();
        $this->getJson(self::ROOT)->assertForbidden();
        $this->owner->forceFill(['email_verified_at' => now(), 'status' => User::STATUS_SUSPENDED])->save();
        $this->getJson(self::ROOT)->assertForbidden();
        $this->owner->forceFill(['status' => User::STATUS_ACTIVE])->save();
        $this->actingAs($this->owner);
        $this->shop->delete();
        $this->getJson(self::ROOT)->assertNotFound();
    }

    #[DataProvider('inactiveShops')]
    public function test_non_active_shop_is_read_only(string $status): void
    {
        $id = $this->create();
        $this->shop->update(['status' => $status]);
        $this->get('/shop-owner/coupons')->assertInertia(fn (Assert $page) => $page->where('canManage', false)->has('coupons.data', 1));
        $this->postJson(self::ROOT, $this->input(['code' => 'NEW10']))->assertUnprocessable()->assertJsonValidationErrors('coupon');
        $this->putJson(self::ROOT.'/'.$id, $this->input(['revision' => 1]))->assertUnprocessable();
        $this->deleteJson(self::ROOT.'/'.$id, ['revision' => 1])->assertUnprocessable();
        $this->assertDatabaseHas('coupons', ['id' => $id, 'status' => 'ACTIVE', 'revision' => 1]);
    }

    public static function inactiveShops(): array
    {
        return array_map(fn (ShopStatus $status) => [$status->value], array_filter(ShopStatus::cases(), fn ($status) => $status !== ShopStatus::Active));
    }

    #[DataProvider('invalidInputs')]
    public function test_validation_is_vietnamese_even_with_english_locale(string $field, mixed $value): void
    {
        app()->setLocale('en');
        $response = $this->postJson(self::ROOT, $this->input([$field => $value]))->assertUnprocessable()->assertJsonValidationErrors($field)
            ->assertJsonPath('message', 'Vui lòng kiểm tra thông tin đã nhập.');
        $message = $response->json('errors.'.$field.'.0');
        $this->assertDoesNotMatchRegularExpression('/The |field|must |required|valid date/', $message);
        $this->assertDatabaseCount('coupons', 0);
    }

    public static function invalidInputs(): array
    {
        return [
            ['code', ''], ['code', str_repeat('A', 31)], ['code', '<script>'], ['code', ['ARRAY']],
            ['discountType', 'PLATFORM'], ['discountValue', 0], ['discountValue', -1], ['discountValue', '1.5'], ['discountValue', 101],
            ['minimumOrder', '-1'], ['minimumOrder', '1.001'], ['minimumOrder', '1e5'], ['minimumOrder', '1000000000000'],
            ['maximumDiscount', 0], ['maximumDiscount', '-1'], ['maximumDiscount', '1.234'],
            ['usageLimit', 0], ['usageLimit', -1], ['usageLimit', '2.5'], ['usageLimit', Coupon::MAX_COUNT + 1],
            ['startAt', 'tomorrow'], ['endAt', 'invalid'], ['endAt', now()->subDays(2)->toIso8601String()],
            ['status', 'EXPIRED'],
        ];
    }

    public function test_duplicate_codes_and_equal_or_offset_inverted_dates_are_rejected(): void
    {
        $id = $this->create();
        $this->postJson(self::ROOT, $this->input(['code' => 'shop10']))->assertUnprocessable()->assertJsonValidationErrors('code');
        $this->putJson(self::ROOT.'/'.$id, $this->input())->assertUnprocessable()->assertJsonValidationErrors('revision');
        $this->postJson(self::ROOT, $this->input(['code' => 'DATES', 'endAt' => '2026-12-20T10:00:00+07:00', 'startAt' => '2026-12-20T04:00:00Z']))
            ->assertUnprocessable()->assertJsonValidationErrors('endAt');
        $this->postJson(self::ROOT, $this->input(['code' => 'DATES', 'endAt' => '2026-12-20T10:00:00+07:00', 'startAt' => '2026-12-20T03:00:00Z']))
            ->assertUnprocessable()->assertJsonValidationErrors('endAt');
    }

    public function test_dates_must_be_ordered_at_database_second_precision(): void
    {
        $this->postJson(self::ROOT, $this->input([
            'startAt' => '2026-12-20T03:00:00.100Z',
            'endAt' => '2026-12-20T10:00:00.900+07:00',
        ]))->assertUnprocessable()->assertJsonValidationErrors('endAt');
    }

    public function test_filters_have_matching_effective_states_and_literal_search(): void
    {
        $this->freezeTime();
        $this->create(['code' => 'ACTIVE_10']);
        $this->create(['code' => 'ACTIVEA10']);
        $this->create(['code' => 'FUTURE', 'startAt' => now()->addHour()->toIso8601String()]);
        $this->create(['code' => 'EXPIRED', 'endAt' => now()->toIso8601String()]);
        $this->create(['code' => 'INACTIVE', 'status' => 'INACTIVE']);
        $used = $this->create(['code' => 'EMPTY', 'usageLimit' => 1]);
        DB::table('coupons')->where('id', $used)->update(['used_count' => 1]);
        foreach (['SCHEDULED' => 'FUTURE', 'EXPIRED' => 'EXPIRED', 'INACTIVE' => 'INACTIVE', 'EXHAUSTED' => 'EMPTY'] as $state => $code) {
            $this->getJson(self::ROOT.'?status='.$state)->assertJsonCount(1, 'data.data')->assertJsonPath('data.data.0.code', $code)->assertJsonPath('data.data.0.state', $state);
        }
        $this->getJson(self::ROOT.'?status=ACTIVE')->assertJsonCount(2, 'data.data');
        $this->getJson(self::ROOT.'?search=active_')->assertJsonCount(1, 'data.data')->assertJsonPath('data.data.0.code', 'ACTIVE_10');
        $this->getJson(self::ROOT.'?search=%25')->assertJsonCount(0, 'data.data');
        $this->getJson(self::ROOT.'?status=INVALID')->assertUnprocessable()->assertJsonValidationErrors('status');
        $this->getJson(self::ROOT.'?page=-1')->assertUnprocessable()->assertJsonValidationErrors('page');
    }

    public function test_pagination_keeps_filters_and_web_redirects_to_last_existing_page(): void
    {
        for ($i = 0; $i < 21; $i++) {
            $this->create(['code' => 'PAGE'.$i]);
        }
        $this->getJson(self::ROOT.'?search=PAGE')->assertJsonCount(20, 'data.data')->assertJsonPath('data.last_page', 2);
        $this->getJson(self::ROOT.'?page=2&search=PAGE')->assertJsonCount(1, 'data.data');
        $this->get('/shop-owner/coupons?page=99&search=PAGE')->assertRedirect('/shop-owner/coupons?search=PAGE&page=2');
    }

    public function test_web_validation_redirects_and_mutations_require_csrf(): void
    {
        $this->from('/shop-owner/coupons')->post('/shop-owner/coupons', $this->input(['discountValue' => 0]))
            ->assertRedirect('/shop-owner/coupons')->assertSessionHasErrors('discountValue');
        $this->app->bind(PreventRequestForgery::class, fn ($app) => new class($app, $app['encrypter']) extends PreventRequestForgery
        {
            protected function runningUnitTests(): bool
            {
                return false;
            }
        });
        $this->postJson(self::ROOT, $this->input())->assertStatus(419);
        $this->postJson('/shop-owner/coupons', $this->input())->assertStatus(419);
        $this->assertDatabaseCount('coupons', 0);
    }
}
