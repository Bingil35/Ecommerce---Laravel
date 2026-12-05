<?php

namespace Tests\Feature\Auth;

use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use Tests\TestCase;

class LoginRulesTest extends TestCase
{
    use RefreshDatabase;

    private function userWithRole(string $role, array $attributes = []): User
    {
        $user = User::factory()->create($attributes);
        $user->roles()->attach(Role::firstOrCreate(['name' => $role]));

        return $user;
    }

    public function test_unknown_email_and_wrong_password_return_the_same_message(): void
    {
        $user = User::factory()->create();
        $message = 'Email hoặc mật khẩu không chính xác.';

        $this->postJson(route('login.store'), ['email' => 'nobody@example.test', 'password' => 'password'])
            ->assertUnprocessable()
            ->assertExactJson(['message' => $message, 'errors' => ['email' => [$message]]]);

        $this->postJson(route('login.store'), ['email' => $user->email, 'password' => 'wrong-password'])
            ->assertUnprocessable()
            ->assertExactJson(['message' => $message, 'errors' => ['email' => [$message]]]);

        $this->assertGuest();
    }

    public function test_inactive_account_cannot_create_a_session(): void
    {
        $user = User::factory()->create(['status' => User::STATUS_INACTIVE]);

        $this->postJson(route('login.store'), ['email' => $user->email, 'password' => 'password'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['email' => trans('auth.inactive')]);
        $this->assertGuest();

        // Sai mật khẩu thì vẫn chỉ thấy thông báo chung, không lộ trạng thái tài khoản.
        $this->postJson(route('login.store'), ['email' => $user->email, 'password' => 'wrong-password'])
            ->assertJsonValidationErrors(['email' => 'Email hoặc mật khẩu không chính xác.']);
        $this->assertGuest();
    }

    public function test_every_non_active_status_is_blocked_from_logging_in(): void
    {
        foreach ([...User::LOCKED_STATUSES, 'PENDING', 'active', ''] as $status) {
            $user = User::factory()->create();
            $user->forceFill(['status' => $status])->save();

            $this->postJson(route('login.store'), ['email' => $user->email, 'password' => 'password'])
                ->assertUnprocessable()
                ->assertJsonValidationErrors(['email' => trans('auth.inactive')]);

            $this->assertGuest();
        }
    }

    public function test_lock_accepts_each_locked_status_and_rejects_others(): void
    {
        foreach (User::LOCKED_STATUSES as $status) {
            $user = User::factory()->create();
            $this->insertSession("s-{$status}", $user->id);

            $user->lock($status);

            $this->assertSame($status, $user->fresh()->status);
            $this->assertDatabaseMissing('sessions', ['id' => "s-{$status}"]);
        }

        $this->expectException(InvalidArgumentException::class);
        User::factory()->create()->lock(User::STATUS_ACTIVE);
    }

    public function test_banned_account_is_logged_out_mid_session(): void
    {
        $user = $this->userWithRole('CUSTOMER');
        $this->actingAs($user);
        $user->forceFill(['status' => User::STATUS_BANNED])->save();

        $this->getJson(route('dashboard'))->assertForbidden();

        $this->assertGuest();
    }

    public function test_email_is_matched_case_insensitively(): void
    {
        $user = User::factory()->create(['email' => 'case@example.test']);

        $this->post(route('login.store'), ['email' => 'CASE@Example.test', 'password' => 'password']);

        $this->assertAuthenticatedAs($user);
    }

    public function test_remember_me_sets_a_recaller_cookie_backed_by_remember_token(): void
    {
        $user = User::factory()->create(['remember_token' => null]);

        $response = $this->post(route('login.store'), [
            'email' => $user->email,
            'password' => 'password',
            'remember' => 'on',
        ]);

        $recaller = Auth::guard('web')->getRecallerName();
        $response->assertCookie($recaller);
        $this->assertNotNull($token = $user->fresh()->remember_token);
        $this->assertStringContainsString($token, $response->getCookie($recaller)->getValue());
    }

    public function test_login_without_remember_sets_no_recaller_cookie(): void
    {
        $user = User::factory()->create();

        $this->post(route('login.store'), ['email' => $user->email, 'password' => 'password'])
            ->assertCookieMissing(Auth::guard('web')->getRecallerName());
    }

    public function test_successful_login_records_last_login_at_without_touching_updated_at(): void
    {
        $user = User::factory()->create(['updated_at' => now()->subDay()]);
        $updatedAt = $user->fresh()->updated_at;
        $this->freezeSecond();

        $this->post(route('login.store'), ['email' => $user->email, 'password' => 'password']);

        $this->assertAuthenticatedAs($user);
        $this->assertTrue($user->fresh()->last_login_at->equalTo(now()));
        $this->assertTrue($user->fresh()->updated_at->equalTo($updatedAt));
    }

    public function test_failed_or_blocked_login_does_not_record_last_login_at(): void
    {
        $user = User::factory()->create();
        $locked = User::factory()->create(['status' => User::STATUS_INACTIVE]);

        $this->post(route('login.store'), ['email' => $user->email, 'password' => 'wrong-password']);
        $this->post(route('login.store'), ['email' => $locked->email, 'password' => 'password']);

        $this->assertGuest();
        $this->assertNull($user->fresh()->last_login_at);
        $this->assertNull($locked->fresh()->last_login_at);
    }

    public function test_json_login_returns_redirect_target(): void
    {
        $user = $this->userWithRole('CUSTOMER');

        $this->postJson(route('login.store'), ['email' => $user->email, 'password' => 'password'])
            ->assertOk()
            ->assertExactJson(['two_factor' => false, 'redirect' => '/dashboard']);
    }

    public function test_users_are_redirected_to_their_role_home_after_login(): void
    {
        $cases = [
            'CUSTOMER' => route('dashboard', absolute: false),
            'SHOP_OWNER' => route('shop-owner.dashboard', absolute: false),
            'ADMIN' => route('admin.dashboard', absolute: false),
        ];

        foreach ($cases as $role => $home) {
            $user = $this->userWithRole($role);

            $this->post(route('login.store'), ['email' => $user->email, 'password' => 'password'])
                ->assertRedirect($home);

            $this->post(route('logout'));
        }
    }

    public function test_account_locked_mid_session_is_logged_out_with_403_json(): void
    {
        $user = $this->userWithRole('CUSTOMER');
        $this->actingAs($user);
        $user->forceFill(['status' => User::STATUS_INACTIVE])->save();

        $this->getJson(route('dashboard'))
            ->assertForbidden()
            ->assertExactJson(['message' => trans('auth.inactive')]);

        $this->assertGuest();
    }

    public function test_account_locked_mid_session_is_sent_back_to_login_for_inertia(): void
    {
        $user = $this->userWithRole('CUSTOMER');
        $this->actingAs($user);
        $user->forceFill(['status' => User::STATUS_INACTIVE])->save();

        $this->withHeaders(['X-Inertia' => 'true'])
            ->patch(route('profile.update'), ['name' => 'Hacker', 'email' => $user->email])
            ->assertRedirect(route('login'))
            ->assertSessionHasErrors(['email' => trans('auth.inactive')]);

        $this->assertGuest();
    }

    public function test_locking_an_account_removes_its_stored_sessions(): void
    {
        $user = $this->userWithRole('CUSTOMER');
        $other = $this->userWithRole('CUSTOMER');
        $this->insertSession('s-user', $user->id);
        $this->insertSession('s-other', $other->id);
        $oldRememberToken = $user->remember_token;

        $user->lock();

        $this->assertFalse($user->fresh()->isActive());
        $this->assertNotSame($oldRememberToken, $user->fresh()->remember_token);
        $this->assertDatabaseMissing('sessions', ['id' => 's-user']);
        $this->assertDatabaseHas('sessions', ['id' => 's-other']);
    }

    public function test_logout_invalidates_the_session_and_regenerates_the_csrf_token(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->withSession(['_token' => 'old-csrf-token', 'cart' => 'secret'])
            ->post(route('logout'))
            ->assertRedirect('/')
            ->assertSessionMissing('cart');

        $this->assertGuest();
        $this->assertNotSame('old-csrf-token', session()->token());
    }

    public function test_json_logout_returns_204(): void
    {
        $this->actingAs(User::factory()->create())
            ->postJson(route('logout'))
            ->assertNoContent();

        $this->assertGuest();
    }

    public function test_guest_json_requests_receive_401_in_vietnamese(): void
    {
        $this->getJson(route('dashboard'))
            ->assertUnauthorized()
            ->assertExactJson(['message' => 'Bạn cần đăng nhập để tiếp tục.']);
    }

    public function test_role_area_returns_403_json_in_vietnamese(): void
    {
        $this->actingAs($this->userWithRole('CUSTOMER'))
            ->getJson(route('admin.dashboard'))
            ->assertForbidden()
            ->assertExactJson(['message' => 'Bạn không có quyền thực hiện thao tác này.']);
    }

    private function insertSession(string $id, int $userId): void
    {
        DB::table('sessions')->insert([
            'id' => $id,
            'user_id' => $userId,
            'ip_address' => '127.0.0.1',
            'user_agent' => 'phpunit',
            'payload' => '',
            'last_activity' => now()->getTimestamp(),
        ]);
    }
}
