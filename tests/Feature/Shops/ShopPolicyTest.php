<?php

namespace Tests\Feature\Shops;

use App\Models\Shop;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Gate;
use Tests\TestCase;

class ShopPolicyTest extends TestCase
{
    use RefreshDatabase;

    private function userWithRole(string $role): User
    {
        $user = User::factory()->create();
        $user->assignRole($role);

        return $user;
    }

    public function test_the_shop_owner_can_view_update_and_delete_their_shop()
    {
        $owner = $this->userWithRole('SHOP_OWNER');
        $shop = Shop::factory()->for($owner, 'owner')->create();

        foreach (['view', 'update', 'delete'] as $ability) {
            $this->assertTrue(Gate::forUser($owner)->allows($ability, $shop), $ability);
        }
    }

    public function test_another_shop_owner_is_denied_with_a_readable_message()
    {
        $shop = Shop::factory()->create();
        $stranger = $this->userWithRole('SHOP_OWNER');

        foreach (['view', 'update', 'delete'] as $ability) {
            $response = Gate::forUser($stranger)->inspect($ability, $shop);

            $this->assertFalse($response->allowed(), $ability);
            $this->assertSame('Bạn không có quyền truy cập cửa hàng này.', $response->message());
        }
    }

    public function test_the_owner_needs_the_shop_owner_role()
    {
        $customer = $this->userWithRole('CUSTOMER');
        $shop = Shop::factory()->for($customer, 'owner')->create();

        $this->assertTrue(Gate::forUser($customer)->denies('view', $shop));
    }

    public function test_an_admin_can_manage_any_shop()
    {
        $shop = Shop::factory()->create();

        $this->assertTrue(Gate::forUser($this->userWithRole('ADMIN'))->allows('update', $shop));
    }

    public function test_an_inactive_owner_is_denied()
    {
        $owner = $this->userWithRole('SHOP_OWNER');
        $shop = Shop::factory()->for($owner, 'owner')->create();
        $owner->forceFill(['status' => 'INACTIVE'])->save();

        $this->assertTrue(Gate::forUser($owner)->denies('update', $shop));
    }
}
