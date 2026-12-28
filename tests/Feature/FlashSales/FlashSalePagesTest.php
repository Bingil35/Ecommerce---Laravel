<?php

namespace Tests\Feature\FlashSales;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class FlashSalePagesTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
    }

    public function test_guests_can_browse_the_customer_page_and_public_api(): void
    {
        $this->get('/flash-sales')->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('storefront/flash-sales')->where('auth.user', null)
            ->missing('campaigns')->missing('shops'));
        $this->getJson('/api/public/flash-sales')->assertOk()->assertJsonCount(0, 'data.campaigns.data');
        $this->get('/manage/flash-sales')->assertRedirect(route('login'));
        $this->getJson('/api/manage/flash-sales')->assertUnauthorized();
    }

    #[DataProvider('roles')]
    public function test_public_page_is_the_same_storefront_for_every_role(string $role): void
    {
        $user = User::factory()->create();
        $user->assignRole($role);

        $this->actingAs($user)->get('/flash-sales')->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('storefront/flash-sales')->where('auth.roles', [$role]));
    }

    public function test_customer_cannot_open_management_or_call_its_endpoints(): void
    {
        $user = User::factory()->create();
        $user->assignRole('CUSTOMER');
        $this->actingAs($user);
        $this->get('/manage/flash-sales')->assertForbidden();
        foreach (['/api/manage/flash-sales', '/api/manage/flash-sales/shops', '/api/manage/flash-sales/variants'] as $url) {
            $this->getJson($url)->assertForbidden();
        }
        $id = (string) Str::uuid();
        $this->postJson('/api/manage/flash-sales', [])->assertForbidden();
        $this->putJson('/api/manage/flash-sales/'.$id, [])->assertForbidden();
        $this->postJson('/api/manage/flash-sales/'.$id.'/actions', ['action' => 'approve', 'revision' => 1])->assertForbidden();
    }

    #[DataProvider('managementRoles')]
    public function test_only_verified_active_managers_can_open_campaign_management(string $role): void
    {
        $user = User::factory()->create();
        $user->assignRole($role);
        $this->actingAs($user)->get('/manage/flash-sales')->assertOk()->assertInertia(fn (Assert $page) => $page->component('flash-sales/manage'));
        $this->getJson('/api/manage/flash-sales')->assertOk();
    }

    public function test_unverified_or_suspended_admin_cannot_manage_campaigns(): void
    {
        $unverified = User::factory()->unverified()->create();
        $unverified->assignRole('ADMIN');
        $this->actingAs($unverified)->get('/manage/flash-sales')->assertRedirect(route('verification.notice'));
        $this->getJson('/api/manage/flash-sales')->assertForbidden();

        $suspended = User::factory()->create(['status' => User::STATUS_SUSPENDED]);
        $suspended->assignRole('ADMIN');
        $this->actingAs($suspended)->getJson('/api/manage/flash-sales')->assertForbidden();
    }

    /** @return array<string, array{string}> */
    public static function roles(): array
    {
        return ['customer' => ['CUSTOMER'], ...self::managementRoles()];
    }

    /** @return array<string, array{string}> */
    public static function managementRoles(): array
    {
        return ['shop owner' => ['SHOP_OWNER'], 'admin' => ['ADMIN']];
    }
}
