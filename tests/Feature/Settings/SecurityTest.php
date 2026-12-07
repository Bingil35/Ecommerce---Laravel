<?php

namespace Tests\Feature\Settings;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Inertia\Testing\AssertableInertia as Assert;
use Laravel\Fortify\Features;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Tests\TestCase;

class SecurityTest extends TestCase
{
    use RefreshDatabase;

    public function test_security_page_is_displayed(): void
    {
        $this->assertFalse(Features::enabled(Features::twoFactorAuthentication()));

        $user = User::factory()->create();

        $this->actingAs($user)
            ->withSession(['auth.password_confirmed_at' => time()])
            ->get(route('security.edit'))
            ->assertInertia(fn (Assert $page) => $page
                ->component('settings/security')
                ->where('passwordRules', fn ($rules) => is_string($rules) && str_contains($rules, 'minlength: 8'))
                ->missing('twoFactorEnabled')
                ->missing('requiresConfirmation'),
            );
    }

    public function test_security_page_requires_password_confirmation(): void
    {
        $user = User::factory()->create();

        $response = $this->actingAs($user)
            ->get(route('security.edit'));

        $response->assertRedirect(route('password.confirm'));
    }

    public function test_expired_password_confirmation_must_be_renewed(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->withSession(['auth.password_confirmed_at' => time() - (int) config('auth.password_timeout') - 1])
            ->get(route('security.edit'))
            ->assertRedirect(route('password.confirm'));
    }

    public function test_password_can_be_updated(): void
    {
        $user = User::factory()->create();
        $oldRememberToken = $user->remember_token;
        $this->assertNotNull($oldRememberToken);

        $response = $this
            ->actingAs($user)
            ->from(route('security.edit'))
            ->put(route('user-password.update'), [
                'current_password' => 'password',
                'password' => 'New-Password123',
                'password_confirmation' => 'New-Password123',
            ]);

        $response
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('security.edit'))
            ->assertCookieExpired(Auth::getRecallerName());

        $this->assertTrue(Hash::check('New-Password123', $user->refresh()->password));
        $this->assertFalse(Hash::check('password', $user->password));
        $this->assertAuthenticatedAs($user);
        $this->assertNotSame($oldRememberToken, $user->remember_token);
        $this->assertNull(Auth::getProvider()->retrieveByToken($user->id, $oldRememberToken));
    }

    public function test_correct_password_must_be_provided_to_update_password(): void
    {
        $user = User::factory()->create();
        $credentials = $user->only(['password', 'remember_token']);

        $response = $this
            ->actingAs($user)
            ->from(route('security.edit'))
            ->put(route('user-password.update'), [
                'current_password' => 'wrong-password',
                'password' => 'New-Password123',
                'password_confirmation' => 'New-Password123',
            ]);

        $response
            ->assertSessionHasErrors('current_password')
            ->assertRedirect(route('security.edit'));

        $this->assertSame($credentials, $user->refresh()->only(['password', 'remember_token']));
    }

    public function test_guests_cannot_view_security_settings_or_change_passwords(): void
    {
        $this->get(route('security.edit'))->assertRedirect(route('login'));
        $this->put(route('user-password.update'), $this->passwordInput())
            ->assertRedirect(route('login'));
    }

    public function test_unverified_accounts_must_verify_email_before_using_security_settings(): void
    {
        $user = User::factory()->unverified()->create();
        $originalPassword = $user->password;

        $this->actingAs($user)->get(route('security.edit'))->assertRedirect(route('verification.notice'));
        $this->put(route('user-password.update'), $this->passwordInput())
            ->assertRedirect(route('verification.notice'));

        $this->assertSame($originalPassword, $user->refresh()->password);
    }

    /** @param array<string, string|null> $changes */
    #[DataProvider('invalidPasswords')]
    public function test_invalid_password_changes_preserve_existing_credentials(array $changes, string $field): void
    {
        $user = User::factory()->create();
        $credentials = $user->only(['password', 'remember_token']);

        $this->actingAs($user)->putJson(route('user-password.update'), [
            ...$this->passwordInput(),
            ...$changes,
        ])->assertUnprocessable()->assertJsonValidationErrors($field);

        $this->assertSame($credentials, $user->refresh()->only(['password', 'remember_token']));
        $this->assertAuthenticatedAs($user);
    }

    /** @return array<string, array{array<string, string|null>, string}> */
    public static function invalidPasswords(): array
    {
        return [
            'missing current password' => [['current_password' => null], 'current_password'],
            'missing new password' => [['password' => null], 'password'],
            'too short' => [['password' => 'Abc123', 'password_confirmation' => 'Abc123'], 'password'],
            'missing uppercase' => [['password' => 'newpassword123', 'password_confirmation' => 'newpassword123'], 'password'],
            'missing number' => [['password' => 'NewPassword', 'password_confirmation' => 'NewPassword'], 'password'],
            'mismatched confirmation' => [['password_confirmation' => 'Different123'], 'password'],
            'missing confirmation' => [['password_confirmation' => null], 'password'],
        ];
    }

    public function test_password_changes_only_affect_the_current_account(): void
    {
        $user = User::factory()->create();
        $other = User::factory()->create();
        $otherCredentials = $other->only(['password', 'remember_token']);
        $originalEmail = $user->email;

        $this->actingAs($user)->put(route('user-password.update'), [
            ...$this->passwordInput(),
            'id' => $other->id,
            'user_id' => $other->id,
            'email' => $other->email,
            'status' => User::STATUS_BANNED,
            'roles' => ['ADMIN'],
        ])->assertSessionHasNoErrors();

        $this->assertTrue(Hash::check('New-Password123', $user->refresh()->password));
        $this->assertSame($originalEmail, $user->email);
        $this->assertTrue($user->isActive());
        $this->assertFalse($user->hasRole('ADMIN'));
        $this->assertSame($otherCredentials, $other->refresh()->only(['password', 'remember_token']));
    }

    #[DataProvider('lockedStatuses')]
    public function test_locked_accounts_cannot_change_passwords(string $status): void
    {
        $user = User::factory()->create(['status' => $status]);
        $originalPassword = $user->password;

        $this->actingAs($user)->putJson(route('user-password.update'), $this->passwordInput())->assertForbidden();

        $this->assertSame($originalPassword, $user->refresh()->password);
    }

    /** @return array<string, array{string}> */
    public static function lockedStatuses(): array
    {
        return [
            'inactive' => [User::STATUS_INACTIVE],
            'suspended' => [User::STATUS_SUSPENDED],
            'banned' => [User::STATUS_BANNED],
        ];
    }

    public function test_rate_limited_requests_do_not_change_the_password(): void
    {
        $user = User::factory()->create();
        $originalPassword = $user->password;
        $this->actingAs($user);

        for ($attempt = 0; $attempt < 6; $attempt++) {
            $this->putJson(route('user-password.update'), [
                ...$this->passwordInput(),
                'current_password' => 'wrong-password',
            ])->assertUnprocessable();
        }

        $this->putJson(route('user-password.update'), $this->passwordInput())
            ->assertTooManyRequests()->assertHeader('Retry-After');

        $this->assertSame($originalPassword, $user->refresh()->password);
    }

    public function test_a_cancelled_save_is_not_reported_as_a_successful_password_change(): void
    {
        $user = User::factory()->create();
        $credentials = $user->only(['password', 'remember_token']);
        User::saving(fn (): bool => false);

        $this->actingAs($user)->put(route('user-password.update'), $this->passwordInput())
            ->assertServerError()->assertSessionMissing('inertia.flash_data.toast');

        $this->assertSame($credentials, $user->refresh()->only(['password', 'remember_token']));
        $this->assertAuthenticatedAs($user);
    }

    public function test_a_failure_after_saving_rolls_back_the_password_and_remember_token(): void
    {
        $user = User::factory()->create();
        $credentials = $user->only(['password', 'remember_token']);
        User::updated(function (): void {
            throw new RuntimeException('Simulated account update failure.');
        });

        $this->actingAs($user)->put(route('user-password.update'), $this->passwordInput())->assertServerError();

        $this->assertSame($credentials, $user->refresh()->only(['password', 'remember_token']));
        $this->assertAuthenticatedAs($user);
    }

    /** @return array<string, string> */
    private function passwordInput(): array
    {
        return [
            'current_password' => 'password',
            'password' => 'New-Password123',
            'password_confirmation' => 'New-Password123',
        ];
    }
}
