<?php

namespace Tests\Feature\Admin;

use App\Enums\ShopStatus;
use App\Http\Resources\ShopResource;
use App\Models\Shop;
use App\Models\User;
use App\Services\Admin\AccountShopManagement;
use App\Services\Admin\ModerationNotifications;
use Illuminate\Contracts\Encryption\Encrypter;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia as Assert;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Tests\TestCase;

class AccountShopManagementTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    public function test_out_of_range_user_page_keeps_filters_and_returns_to_last_page(): void
    {
        User::factory()->count(21)->create(['name' => 'Filtered', 'status' => 'ACTIVE']);
        $this->get('/admin/users?search=Filtered&status=ACTIVE&page=3')
            ->assertRedirect('/admin/users?search=Filtered&status=ACTIVE&page=2');
    }

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        config(['inertia.ssr.enabled' => false, 'app.locale' => 'en']);
        $this->admin = User::factory()->create();
        $this->admin->assignRole('ADMIN');
        $this->actingAs($this->admin);
    }

    private function userVersion(User $user): string
    {
        return $this->app->make(AccountShopManagement::class)->userData($user->refresh())['version'];
    }

    private function shopVersion(Shop $shop): string
    {
        return $this->app->make(AccountShopManagement::class)->shopData($shop->refresh())['version'];
    }

    private function changeShop(Shop $shop, string $status, array $extra = []): TestResponse
    {
        return $this->patchJson('/api/admin/shops/'.$shop->id.'/status', [
            'status' => $status, 'version' => $this->shopVersion($shop), 'note' => 'Lý do xét duyệt', ...$extra,
        ]);
    }

    public function test_admin_can_search_filter_and_view_users_without_authentication_secrets(): void
    {
        $target = User::factory()->create(['name' => 'Khách cần tìm', 'email' => 'customer@example.test']);
        $target->assignRole('CUSTOMER');
        $response = $this->getJson('/api/admin/users?search=customer%40example.test&status=ACTIVE&role=CUSTOMER')
            ->assertOk()->assertJsonCount(1, 'data.data')->assertJsonPath('data.data.0.id', $target->id);
        foreach (['password', 'remember_token', 'two_factor_secret', 'two_factor_recovery_codes'] as $secret) {
            $response->assertJsonMissingPath('data.data.0.'.$secret);
        }
        $this->get('/admin/users')->assertInertia(fn (Assert $page) => $page->component('admin/users')->has('users.data', 2));
        $this->getJson('/api/admin/users?search=not-a-user')->assertJsonCount(0, 'data.data');
    }

    public function test_locking_a_user_revokes_only_their_sessions_and_remember_cookie_then_unlock_allows_access(): void
    {
        $target = User::factory()->create(['remember_token' => 'old-remember-token']);
        $target->assignRole('CUSTOMER');
        foreach ([['target-session', $target->id], ['admin-session', $this->admin->id]] as [$id, $userId]) {
            DB::table('sessions')->insert(['id' => $id, 'user_id' => $userId, 'payload' => '', 'last_activity' => time()]);
        }
        $this->patchJson('/api/admin/users/'.$target->id.'/status', [
            'status' => 'SUSPENDED', 'version' => $this->userVersion($target), 'roles' => ['ADMIN'], 'email' => 'tampered@example.test',
        ])->assertOk()->assertJsonPath('data.status', 'SUSPENDED');
        $this->assertNotSame('old-remember-token', $target->refresh()->remember_token);
        $this->assertFalse($target->hasRole('ADMIN'));
        $this->assertNotSame('tampered@example.test', $target->email);
        $this->assertDatabaseMissing('sessions', ['id' => 'target-session']);
        $this->assertDatabaseHas('sessions', ['id' => 'admin-session']);
        $this->assertDatabaseHas('notifications', ['user_id' => $target->id, 'reference_type' => 'SYSTEM', 'is_read' => false]);
        $this->actingAs($target)->getJson('/dashboard')->assertForbidden();
        $this->actingAs($this->admin)->patchJson('/api/admin/users/'.$target->id.'/status', [
            'status' => 'ACTIVE', 'version' => $this->userVersion($target),
        ])->assertOk();
        $this->actingAs($target->refresh())->get('/dashboard')->assertRedirect('/');
    }

    public function test_admin_cannot_lock_their_own_account_or_overwrite_a_stale_user_status(): void
    {
        $this->patchJson('/api/admin/users/'.$this->admin->id.'/status', [
            'status' => 'BANNED', 'version' => $this->userVersion($this->admin),
        ])->assertUnprocessable()->assertJsonValidationErrors('status');
        $target = User::factory()->create();
        $version = $this->userVersion($target);
        $this->patchJson('/api/admin/users/'.$target->id.'/status', ['status' => 'BANNED', 'version' => $version])->assertOk();
        $this->patchJson('/api/admin/users/'.$target->id.'/status', ['status' => 'ACTIVE', 'version' => $version])
            ->assertUnprocessable()->assertJsonValidationErrors('version');
        $this->assertSame('BANNED', $target->refresh()->status);
        $this->assertDatabaseCount('notifications', 1);
    }

    public function test_same_status_with_fresh_version_has_no_duplicate_notification_or_session_side_effect(): void
    {
        $target = User::factory()->create(['remember_token' => 'keep-this-token']);
        for ($attempt = 0; $attempt < 2; $attempt++) {
            $this->patchJson('/api/admin/users/'.$target->id.'/status', ['status' => 'ACTIVE', 'version' => $this->userVersion($target)])->assertOk();
        }
        $this->assertSame('keep-this-token', $target->refresh()->remember_token);
        $this->assertDatabaseCount('notifications', 0);
    }

    public function test_approving_a_shop_grants_seller_role_preserves_customer_role_and_exposes_review_result(): void
    {
        $owner = User::factory()->create();
        $owner->assignRole('CUSTOMER');
        $shop = Shop::factory()->create(['owner_user_id' => $owner->id]);
        $this->getJson('/api/admin/shops?status=PENDING&search='.urlencode($owner->email))
            ->assertOk()->assertJsonPath('data.data.0.id', $shop->id);
        $this->get('/admin/shops')->assertInertia(fn (Assert $page) => $page->component('admin/shops'));
        $this->changeShop($shop, 'ACTIVE')->assertOk()->assertJsonPath('data.status', 'ACTIVE');
        $this->assertTrue($owner->fresh()->hasRole('SHOP_OWNER'));
        $this->assertTrue($owner->fresh()->hasRole('CUSTOMER'));
        $this->assertDatabaseHas('notifications', ['user_id' => $owner->id, 'reference_type' => 'SHOP', 'reference_id' => $shop->id]);
        $this->assertSame('Lý do xét duyệt', ShopResource::make($shop->refresh())->resolve(request())['reviewNote']);
    }

    public function test_rejecting_a_shop_requires_a_reason_and_does_not_grant_seller_role(): void
    {
        $owner = User::factory()->create();
        $owner->assignRole('CUSTOMER');
        $shop = Shop::factory()->create(['owner_user_id' => $owner->id]);
        $this->changeShop($shop, 'REJECTED', ['note' => ''])->assertUnprocessable()->assertJsonValidationErrors('note');
        $this->changeShop($shop, 'REJECTED')->assertOk();
        $this->assertSame(ShopStatus::Rejected, $shop->refresh()->status);
        $this->assertFalse($owner->fresh()->hasRole('SHOP_OWNER'));
        $this->assertDatabaseCount('notifications', 1);
    }

    public function test_shop_profile_edits_in_another_tab_invalidate_the_review_snapshot(): void
    {
        $shop = Shop::factory()->create();
        $version = $this->shopVersion($shop);
        $shop->update(['shop_name' => 'Hồ sơ đã thay đổi']);
        $this->patchJson('/api/admin/shops/'.$shop->id.'/status', ['status' => 'ACTIVE', 'version' => $version])
            ->assertUnprocessable()->assertJsonValidationErrors('version');
        $this->assertSame(ShopStatus::Pending, $shop->refresh()->status);
        $this->assertDatabaseCount('notifications', 0);
    }

    public function test_locked_or_unverified_owners_and_self_review_cannot_be_approved(): void
    {
        foreach ([['status' => 'SUSPENDED'], ['email_verified_at' => null]] as $attributes) {
            $owner = User::factory()->create($attributes);
            $shop = Shop::factory()->create(['owner_user_id' => $owner->id]);
            $this->changeShop($shop, 'ACTIVE')->assertUnprocessable()->assertJsonValidationErrors('status');
        }
        $ownShop = Shop::factory()->create(['owner_user_id' => $this->admin->id]);
        $this->changeShop($ownShop, 'ACTIVE')->assertForbidden();
        $this->assertDatabaseCount('notifications', 0);
    }

    public function test_shop_transitions_keep_closed_shops_terminal_and_never_modify_inventory(): void
    {
        $shop = Shop::factory()->active()->create();
        $this->changeShop($shop, 'REJECTED')->assertUnprocessable();
        foreach (['PAUSED', 'ACTIVE', 'SUSPENDED', 'ACTIVE', 'CLOSED'] as $status) {
            $this->changeShop($shop, $status)->assertOk();
        }
        $this->changeShop($shop, 'ACTIVE')->assertUnprocessable();
        $this->assertSame(ShopStatus::Closed, $shop->refresh()->status);
    }

    public function test_notification_failure_rolls_back_shop_status_and_role_grant(): void
    {
        $owner = User::factory()->create();
        $shop = Shop::factory()->create(['owner_user_id' => $owner->id]);
        $this->mock(ModerationNotifications::class)->shouldReceive('send')->once()->andThrow(new RuntimeException('Simulated notification failure.'));
        $this->changeShop($shop, 'ACTIVE')->assertServerError();
        $this->assertSame(ShopStatus::Pending, $shop->refresh()->status);
        $this->assertFalse($owner->fresh()->hasRole('SHOP_OWNER'));
        $this->assertDatabaseCount('notifications', 0);
    }

    #[DataProvider('restrictedUsers')]
    public function test_every_admin_endpoint_rejects_wrong_roles_locked_accounts_and_guests(?string $role, bool $active, bool $verified, int $expected): void
    {
        $this->app['auth']->forgetGuards();
        if ($role !== null) {
            $user = User::factory()->create(['status' => $active ? 'ACTIVE' : 'SUSPENDED', 'email_verified_at' => $verified ? now() : null]);
            $user->assignRole($role);
            $this->actingAs($user);
        }
        $shop = Shop::factory()->create();
        $target = User::factory()->create();
        $operations = [
            ['GET', '/api/admin/users'], ['GET', '/api/admin/shops'], ['GET', '/api/admin/products/pending'],
            ['PATCH', '/api/admin/users/'.$target->id.'/status'], ['PATCH', '/api/admin/shops/'.$shop->id.'/status'],
            ['PATCH', '/api/admin/products/review-bulk'], ['PATCH', '/api/admin/products/'.$shop->id.'/review'],
            ['GET', '/admin/users'], ['GET', '/admin/shops'], ['GET', '/admin/product-reviews'],
            ['PATCH', '/admin/users/'.$target->id.'/status'], ['PATCH', '/admin/shops/'.$shop->id.'/status'],
            ['PATCH', '/admin/product-reviews/bulk'], ['PATCH', '/admin/product-reviews/'.$shop->id],
        ];
        foreach ($operations as [$method, $url]) {
            if ($role !== null) {
                $this->actingAs($user);
            }
            $this->json($method, $url, ['status' => 'ACTIVE'])->assertStatus($expected);
        }
        $this->assertDatabaseCount('notifications', 0);
    }

    public static function restrictedUsers(): array
    {
        return [[null, true, true, 401], ['CUSTOMER', true, true, 403], ['SHOP_OWNER', true, true, 403],
            ['ADMIN', false, true, 403], ['ADMIN', true, false, 403]];
    }

    public function test_validation_messages_are_vietnamese_and_invalid_data_does_not_mutate(): void
    {
        $target = User::factory()->create();
        $this->patchJson('/api/admin/users/'.$target->id.'/status', ['status' => 'OTHER', 'version' => 'bad'])
            ->assertUnprocessable()->assertJsonPath('message', 'Vui lòng kiểm tra thông tin quản trị.')
            ->assertJsonValidationErrors(['status', 'version']);
        $this->getJson('/api/admin/users?search[]=invalid')->assertUnprocessable()->assertJsonValidationErrors('search');
        $this->getJson('/api/admin/users?status=PENDING')->assertUnprocessable();
        $this->assertSame('ACTIVE', $target->refresh()->status);
        $this->assertDatabaseCount('notifications', 0);
    }

    public function test_failed_notification_rolls_back_account_status_token_and_sessions(): void
    {
        $target = User::factory()->create(['remember_token' => 'original-token']);
        DB::table('sessions')->insert(['id' => 'keep-session', 'user_id' => $target->id, 'payload' => '', 'last_activity' => time()]);
        $this->mock(ModerationNotifications::class)->shouldReceive('send')->andThrow(new RuntimeException('Notification failed.'));
        $this->patchJson('/api/admin/users/'.$target->id.'/status', ['status' => 'BANNED', 'version' => $this->userVersion($target)])->assertServerError();
        $this->assertSame('ACTIVE', $target->refresh()->status);
        $this->assertSame('original-token', $target->remember_token);
        $this->assertDatabaseHas('sessions', ['id' => 'keep-session']);
    }

    public function test_cancelled_model_save_never_changes_status_or_creates_a_notification(): void
    {
        $shop = Shop::factory()->create();
        $version = $this->shopVersion($shop);
        Shop::saving(fn () => false);
        $this->patchJson('/api/admin/shops/'.$shop->id.'/status', ['status' => 'ACTIVE', 'version' => $version])->assertServerError();
        $this->assertSame(ShopStatus::Pending, $shop->refresh()->status);
        $this->assertDatabaseCount('notifications', 0);
    }

    public function test_upgrading_the_admin_schema_keeps_existing_accounts_and_shops(): void
    {
        $shop = Shop::factory()->create();
        $before = $shop->only(['id', 'shop_name', 'status', 'owner_user_id']);
        $migration = require database_path('migrations/2026_12_13_000000_add_admin_management.php');
        $migration->down();
        $migration->up();
        $this->assertSame($before, $shop->refresh()->only(array_keys($before)));
        $this->assertDatabaseHas('users', ['id' => $this->admin->id]);
        $this->assertNull($shop->review_note);
    }

    public function test_admin_mutations_require_a_real_csrf_token(): void
    {
        $this->app->instance(PreventRequestForgery::class, new class($this->app, $this->app->make(Encrypter::class)) extends PreventRequestForgery
        {
            protected function runningUnitTests(): bool
            {
                return false;
            }
        });
        $target = User::factory()->create();
        $shop = Shop::factory()->create();
        $this->withSession(['_token' => 'admin-test-csrf']);
        foreach (['/api/admin/users/'.$target->id.'/status', '/api/admin/shops/'.$shop->id.'/status',
            '/api/admin/products/review-bulk', '/admin/product-reviews/bulk'] as $url) {
            $this->patchJson($url, ['status' => 'ACTIVE'])->assertStatus(419);
        }
        $this->withHeader('X-CSRF-TOKEN', 'admin-test-csrf')->patchJson('/api/admin/users/'.$target->id.'/status', [
            'status' => 'ACTIVE', 'version' => $this->userVersion($target),
        ])->assertOk();
        $this->assertDatabaseCount('notifications', 0);
    }
}
