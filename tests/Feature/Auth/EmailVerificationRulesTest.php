<?php

namespace Tests\Feature\Auth;

use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\URL;
use Tests\TestCase;

class EmailVerificationRulesTest extends TestCase
{
    use RefreshDatabase;

    public function test_unverified_user_can_log_in_but_cannot_use_protected_features(): void
    {
        $user = User::factory()->unverified()->create();

        $this->post(route('login.store'), ['email' => $user->email, 'password' => 'password']);
        $this->assertAuthenticatedAs($user);

        $this->get(route('dashboard'))->assertRedirect(route('verification.notice'));
        $this->getJson(route('dashboard'))
            ->assertForbidden()
            ->assertExactJson(['message' => 'Bạn cần xác minh địa chỉ email trước khi tiếp tục.']);
    }

    public function test_unverified_user_can_still_manage_profile_and_verification(): void
    {
        $user = User::factory()->unverified()->create();

        $this->actingAs($user)->get(route('profile.edit'))->assertOk();
        $this->actingAs($user)->get(route('verification.notice'))->assertOk();
    }

    public function test_verification_link_redirects_to_role_home(): void
    {
        $user = User::factory()->unverified()->create();
        $user->roles()->attach(Role::firstOrCreate(['name' => 'SHOP_OWNER']));

        $url = URL::temporarySignedRoute('verification.verify', now()->addMinutes(60), [
            'id' => $user->id,
            'hash' => sha1($user->email),
        ]);

        $this->actingAs($user)->get($url)
            ->assertRedirect(route('shop-owner.dashboard', absolute: false).'?verified=1');

        $this->assertTrue($user->fresh()->hasVerifiedEmail());
    }

    public function test_verification_link_with_invalid_signature_is_rejected(): void
    {
        $user = User::factory()->unverified()->create();

        $url = URL::temporarySignedRoute('verification.verify', now()->addMinutes(60), [
            'id' => $user->id,
            'hash' => sha1($user->email),
        ]);

        $this->actingAs($user)->get($url.'tampered')->assertForbidden();
        $this->assertFalse($user->fresh()->hasVerifiedEmail());
    }

    public function test_expired_verification_link_is_rejected(): void
    {
        $user = User::factory()->unverified()->create();

        $url = URL::temporarySignedRoute('verification.verify', now()->addMinutes(60), [
            'id' => $user->id,
            'hash' => sha1($user->email),
        ]);

        $this->travel(61)->minutes();

        $this->actingAs($user)->get($url)->assertForbidden();
        $this->assertFalse($user->fresh()->hasVerifiedEmail());
    }
}
