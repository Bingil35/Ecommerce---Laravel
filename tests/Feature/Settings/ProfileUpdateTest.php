<?php

namespace Tests\Feature\Settings;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class ProfileUpdateTest extends TestCase
{
    use RefreshDatabase;

    public function test_profile_page_is_displayed()
    {
        $user = User::factory()->create();

        $response = $this
            ->actingAs($user)
            ->get(route('profile.edit'));

        $response->assertOk();
    }

    public function test_profile_information_can_be_updated()
    {
        $user = User::factory()->create();

        $response = $this
            ->actingAs($user)
            ->patch(route('profile.update'), [
                'name' => 'Test User',
                'email' => 'test@example.com',
            ]);

        $response
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('profile.edit'));

        $user->refresh();

        $this->assertSame('Test User', $user->name);
        $this->assertSame('test@example.com', $user->email);
        $this->assertNull($user->email_verified_at);
    }

    public function test_email_is_stored_in_lowercase_so_the_user_can_still_log_in()
    {
        $user = User::factory()->create();

        $this
            ->actingAs($user)
            ->patch(route('profile.update'), [
                'name' => 'Test User',
                'email' => 'Test@Example.com',
            ])
            ->assertSessionHasNoErrors();

        $this->assertSame('test@example.com', $user->refresh()->email);

        $this->post(route('logout'));

        $this->post(route('login.store'), [
            'email' => 'Test@Example.com',
            'password' => 'password',
        ]);

        $this->assertAuthenticatedAs($user);
    }

    public function test_email_must_be_unique_regardless_of_case()
    {
        User::factory()->create(['email' => 'taken@example.com']);

        $user = User::factory()->create();

        $response = $this
            ->actingAs($user)
            ->from(route('profile.edit'))
            ->patch(route('profile.update'), [
                'name' => 'Test User',
                'email' => 'Taken@Example.com',
            ]);

        $response
            ->assertSessionHasErrors('email')
            ->assertRedirect(route('profile.edit'));
    }

    public function test_email_verification_status_is_unchanged_when_the_email_address_is_unchanged()
    {
        $user = User::factory()->create();

        $response = $this
            ->actingAs($user)
            ->patch(route('profile.update'), [
                'name' => 'Test User',
                'email' => $user->email,
            ]);

        $response
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('profile.edit'));

        $this->assertNotNull($user->refresh()->email_verified_at);
    }

    #[DataProvider('invalidProfileInformation')]
    public function test_invalid_profile_information_does_not_change_the_account(string $name, string $email, string $field): void
    {
        $user = User::factory()->create();
        $originalName = $user->name;
        $originalEmail = $user->email;

        $this->actingAs($user)
            ->from(route('profile.edit'))
            ->patch(route('profile.update'), ['name' => $name, 'email' => $email])
            ->assertSessionHasErrors($field)
            ->assertRedirect(route('profile.edit'));

        $this->assertSame($originalName, $user->refresh()->name);
        $this->assertSame($originalEmail, $user->email);
        $this->assertNotNull($user->email_verified_at);
    }

    /** @return array<string, array{string, string, string}> */
    public static function invalidProfileInformation(): array
    {
        return [
            'empty name' => ['', 'valid@example.com', 'name'],
            'name too long' => [str_repeat('a', 256), 'valid@example.com', 'name'],
            'empty email' => ['Valid Name', '', 'email'],
            'invalid email' => ['Valid Name', 'not-an-email', 'email'],
        ];
    }

    public function test_profile_updates_only_change_allowed_fields_of_the_current_account(): void
    {
        $user = User::factory()->create();
        $otherUser = User::factory()->create();
        $otherProfile = $otherUser->only(['name', 'email']);
        $originalPassword = $user->password;

        $this->actingAs($user)->patch(route('profile.update'), [
            'name' => 'Updated Name',
            'email' => $user->email,
            'id' => $otherUser->id,
            'user_id' => $otherUser->id,
            'status' => User::STATUS_BANNED,
            'roles' => ['ADMIN'],
            'password' => 'unapproved-password',
            'avatar_url' => 'https://example.com/unapproved.png',
            'email_verified_at' => null,
        ])->assertSessionHasNoErrors();

        $this->assertSame('Updated Name', $user->refresh()->name);
        $this->assertTrue($user->isActive());
        $this->assertFalse($user->hasRole('ADMIN'));
        $this->assertSame($originalPassword, $user->password);
        $this->assertNull($user->avatar_url);
        $this->assertNotNull($user->email_verified_at);
        $this->assertSame($otherProfile, $otherUser->refresh()->only(['name', 'email']));
    }

    public function test_unverified_users_can_update_their_own_profile(): void
    {
        $user = User::factory()->unverified()->create();

        $this->actingAs($user)->patch(route('profile.update'), [
            'name' => 'Updated Name',
            'email' => $user->email,
        ])->assertSessionHasNoErrors();

        $this->assertSame('Updated Name', $user->refresh()->name);
        $this->assertNull($user->email_verified_at);
    }

    public function test_user_can_delete_their_account()
    {
        $user = User::factory()->create();

        $response = $this
            ->actingAs($user)
            ->delete(route('profile.destroy'), [
                'password' => 'password',
            ]);

        $response
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('home'));

        $this->assertGuest();
        $this->assertNull($user->fresh());
    }

    public function test_correct_password_must_be_provided_to_delete_account()
    {
        $user = User::factory()->create();

        $response = $this
            ->actingAs($user)
            ->from(route('profile.edit'))
            ->delete(route('profile.destroy'), [
                'password' => 'wrong-password',
            ]);

        $response
            ->assertSessionHasErrors('password')
            ->assertRedirect(route('profile.edit'));

        $this->assertNotNull($user->fresh());
    }
}
