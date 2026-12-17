<?php

namespace Tests\Feature\Shops;

use App\Models\Shop;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/**
 * Trang đăng ký bán hàng và hồ sơ cửa hàng: ai vào được và nhận dữ liệu nào.
 */
class ShopPageTest extends TestCase
{
    use RefreshDatabase;

    private function userWithRoles(string ...$roles): User
    {
        $user = User::factory()->create();

        foreach ($roles as $role) {
            $user->assignRole($role);
        }

        return $user;
    }

    public function test_guests_are_sent_to_login()
    {
        $this->get('/shop-registration')->assertRedirect(route('login'));
        $this->get('/shop-owner/shop')->assertRedirect(route('login'));
    }

    public function test_unverified_accounts_cannot_open_the_pages_or_call_the_api()
    {
        $user = User::factory()->unverified()->create();
        $user->assignRole('CUSTOMER');
        $user->assignRole('SHOP_OWNER');
        $this->actingAs($user);

        $this->get('/shop-registration')->assertRedirect(route('verification.notice'));
        $this->get('/shop-owner/shop')->assertRedirect(route('verification.notice'));
        $this->postJson('/api/customer/shop-registration', ['shopName' => 'Shop A'])->assertForbidden();
        $this->assertSame(0, Shop::query()->count());
    }

    public function test_a_customer_without_a_shop_sees_the_registration_form()
    {
        $this->actingAs($this->userWithRoles('CUSTOMER'))
            ->get('/shop-registration')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('shop/register')->where('shop', null));
    }

    public function test_a_customer_sees_the_status_of_their_own_registration_only()
    {
        $user = $this->userWithRoles('CUSTOMER');
        Shop::factory()->create(['shop_name' => 'Shop người khác']);
        Shop::factory()->for($user, 'owner')->create(['shop_name' => 'Shop của tôi']);

        $this->actingAs($user)
            ->get('/shop-registration')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('shop/register')
                ->where('shop.shopName', 'Shop của tôi')
                ->where('shop.status', 'PENDING')
                ->missing('auth.user.shop'));
    }

    public function test_customers_cannot_open_the_shop_profile_before_approval()
    {
        $user = $this->userWithRoles('CUSTOMER');
        Shop::factory()->for($user, 'owner')->create();

        $this->actingAs($user)->get('/shop-owner/shop')->assertForbidden();
    }

    public function test_shop_owners_are_taken_from_registration_to_their_profile()
    {
        $user = $this->userWithRoles('CUSTOMER', 'SHOP_OWNER');
        Shop::factory()->active()->for($user, 'owner')->create(['shop_name' => 'Shop của tôi']);
        Shop::factory()->active()->create(['shop_name' => 'Shop người khác']);
        $this->actingAs($user);

        $this->get('/shop-registration')->assertRedirect('/shop-owner/shop');
        $this->get('/shop-owner/shop')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('shop/profile')
                ->where('shop.shopName', 'Shop của tôi')
                ->where('shop.status', 'ACTIVE'));
    }

    public function test_a_shop_owner_without_a_shop_gets_the_empty_state()
    {
        $this->actingAs($this->userWithRoles('SHOP_OWNER'))
            ->get('/shop-owner/shop')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('shop/profile')->where('shop', null));
    }
}
