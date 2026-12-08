<?php

namespace Tests\Feature;

use App\Models\Role;
use App\Models\Shop;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Gate;
use Tests\TestCase;

class AuthorizationTest extends TestCase
{
    use RefreshDatabase;

    private function userWithRole(string $role): User
    {
        $user = User::factory()->create();
        $user->roles()->attach(Role::firstOrCreate(['name' => $role]));

        return $user;
    }

    public function test_registration_assigns_customer_role(): void
    {
        $this->post(route('register.store'), [
            'name' => 'New Customer',
            'email' => 'new-customer@example.test',
            'password' => 'Password123',
            'password_confirmation' => 'Password123',
            'terms' => true,
        ])->assertRedirect(route('dashboard', absolute: false));

        $user = User::where('email', 'new-customer@example.test')->firstOrFail();

        $this->assertTrue($user->isActive());
        $this->assertTrue($user->hasRole('CUSTOMER'));
        $this->assertFalse($user->hasRole('ADMIN', 'SHOP_OWNER'));

        $this->actingAs($user)->get(route('profile.edit'))->assertInertia(fn ($page) => $page
            ->where('auth.roles', ['CUSTOMER'])
            ->where('auth.user.status', 'ACTIVE'));
    }

    public function test_role_routes_are_checked_by_the_backend(): void
    {
        $customer = $this->userWithRole('CUSTOMER');

        $this->actingAs($customer)->get('/admin/dashboard')->assertForbidden();
        $this->actingAs($customer)->get('/shop-owner/dashboard')->assertForbidden();
        $shopOwner = $this->userWithRole('SHOP_OWNER');
        $this->assertTrue($shopOwner->isActive());
        $this->assertTrue($shopOwner->hasRole('SHOP_OWNER'));
        $this->actingAs($shopOwner)->get('/shop-owner/dashboard')->assertOk();
        $this->actingAs($this->userWithRole('ADMIN'))->get('/admin/dashboard')->assertOk();
        $this->actingAs($this->userWithRole('ADMIN'))->get('/shop-owner/dashboard')->assertOk();
    }

    public function test_users_can_only_access_their_own_user_data_and_shop(): void
    {
        $owner = $this->userWithRole('SHOP_OWNER');
        $other = $this->userWithRole('SHOP_OWNER');
        $shop = Shop::create(['owner_user_id' => $owner->id, 'shop_name' => 'Owner shop']);

        $this->assertTrue(Gate::forUser($owner)->allows('view', $owner));
        $this->assertFalse(Gate::forUser($owner)->allows('view', $other));
        $this->assertTrue(Gate::forUser($owner)->allows('view', $shop));
        $this->assertFalse(Gate::forUser($other)->allows('view', $shop));
        $this->assertTrue(Gate::forUser($this->userWithRole('ADMIN'))->allows('update', $shop));
    }

    public function test_inactive_accounts_cannot_authenticate_or_use_protected_routes(): void
    {
        $user = $this->userWithRole('CUSTOMER');
        $user->forceFill(['status' => User::STATUS_INACTIVE])->save();

        $this->post(route('login.store'), ['email' => $user->email, 'password' => 'password'])
            ->assertSessionHasErrors('email');
        $this->assertGuest();

        $this->actingAs($user)->get(route('dashboard'))->assertForbidden();
        $this->actingAs($user)->get(route('profile.edit'))->assertForbidden();
    }
}
