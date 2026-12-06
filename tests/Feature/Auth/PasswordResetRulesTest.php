<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use App\Notifications\QueuedResetPassword;
use Illuminate\Contracts\Queue\ShouldBeEncrypted;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Notifications\SendQueuedNotifications;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class PasswordResetRulesTest extends TestCase
{
    use RefreshDatabase;

    public function test_forgot_password_response_is_identical_whether_or_not_the_email_exists(): void
    {
        Notification::fake();
        $user = User::factory()->create();

        $existing = $this->postJson(route('password.email'), ['email' => $user->email])->assertOk();
        $missing = $this->postJson(route('password.email'), ['email' => 'nobody@example.test'])->assertOk();
        // Yêu cầu lặp lại trong thời gian chờ (broker trả RESET_THROTTLED) cũng giống hệt.
        $throttled = $this->postJson(route('password.email'), ['email' => $user->email])->assertOk();

        $this->assertSame($existing->json(), $missing->json());
        $this->assertSame($existing->json(), $throttled->json());
        $this->assertSame(['message' => trans('passwords.sent')], $existing->json());
        Notification::assertSentToTimes($user, QueuedResetPassword::class, 1);
    }

    public function test_forgot_password_web_flow_flashes_the_same_status_for_unknown_email(): void
    {
        Notification::fake();

        $this->from(route('password.request'))
            ->post(route('password.email'), ['email' => 'nobody@example.test'])
            ->assertRedirect(route('password.request'))
            ->assertSessionHasNoErrors()
            ->assertSessionHas('status', trans('passwords.sent'));

        Notification::assertNothingSent();
    }

    public function test_reset_link_is_queued_instead_of_sent_during_the_request(): void
    {
        Queue::fake();
        $user = User::factory()->create();

        $existing = $this->postJson(route('password.email'), ['email' => $user->email])->assertOk();
        $missing = $this->postJson(route('password.email'), ['email' => 'nobody@example.test'])->assertOk();

        $this->assertSame($existing->json(), $missing->json());
        Queue::assertPushed(SendQueuedNotifications::class, fn (SendQueuedNotifications $job) => $job->notification instanceof QueuedResetPassword
            && $job->notifiables->first()->is($user));
        Queue::assertPushed(SendQueuedNotifications::class, 1);
    }

    public function test_queued_reset_link_payload_is_encrypted(): void
    {
        $this->assertInstanceOf(ShouldBeEncrypted::class, new QueuedResetPassword('token'));
        $this->assertInstanceOf(ShouldQueue::class, new QueuedResetPassword('token'));
    }

    public function test_reset_token_can_only_be_used_once(): void
    {
        $user = User::factory()->create();
        $token = Password::broker()->createToken($user);
        $payload = [
            'token' => $token,
            'email' => $user->email,
            'password' => 'NewPassword123',
            'password_confirmation' => 'NewPassword123',
        ];

        $this->postJson(route('password.update'), $payload)
            ->assertOk()
            ->assertExactJson(['message' => trans('passwords.reset')]);

        $this->postJson(route('password.update'), [...$payload, 'password' => 'Another123', 'password_confirmation' => 'Another123'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['email' => trans('passwords.token')]);

        $this->assertTrue(Hash::check('NewPassword123', $user->fresh()->password));
    }

    public function test_expired_reset_token_is_rejected(): void
    {
        $user = User::factory()->create();
        $token = Password::broker()->createToken($user);

        $this->travel(config('auth.passwords.users.expire') + 1)->minutes();

        $this->postJson(route('password.update'), [
            'token' => $token,
            'email' => $user->email,
            'password' => 'NewPassword123',
            'password_confirmation' => 'NewPassword123',
        ])->assertUnprocessable()->assertJsonValidationErrors(['email' => trans('passwords.token')]);

        $this->assertTrue(Hash::check('password', $user->fresh()->password));
    }

    public function test_reset_requires_a_strong_password(): void
    {
        $user = User::factory()->create();

        $this->postJson(route('password.update'), [
            'token' => Password::broker()->createToken($user),
            'email' => $user->email,
            'password' => 'weakpass',
            'password_confirmation' => 'weakpass',
        ])->assertUnprocessable()->assertJsonValidationErrors('password');
    }

    public function test_resetting_the_password_terminates_existing_sessions(): void
    {
        $user = User::factory()->create();
        $other = User::factory()->create();
        DB::table('sessions')->insert([
            ['id' => 'victim-1', 'user_id' => $user->id, 'payload' => '', 'last_activity' => time()],
            ['id' => 'victim-2', 'user_id' => $user->id, 'payload' => '', 'last_activity' => time()],
            ['id' => 'bystander', 'user_id' => $other->id, 'payload' => '', 'last_activity' => time()],
        ]);
        $oldRememberToken = $user->remember_token;

        $this->post(route('password.update'), [
            'token' => Password::broker()->createToken($user),
            'email' => $user->email,
            'password' => 'NewPassword123',
            'password_confirmation' => 'NewPassword123',
        ])->assertRedirect(route('login'))->assertSessionHas('status', trans('passwords.reset'));

        $this->assertSame(0, DB::table('sessions')->where('user_id', $user->id)->count());
        $this->assertDatabaseHas('sessions', ['id' => 'bystander']);
        $this->assertNotSame($oldRememberToken, $user->fresh()->remember_token);
        $this->assertGuest();

        $this->post(route('login.store'), ['email' => $user->email, 'password' => 'NewPassword123']);
        $this->assertAuthenticatedAs($user);
    }

    public function test_resetting_the_password_does_not_unlock_an_inactive_account(): void
    {
        $user = User::factory()->create(['status' => User::STATUS_INACTIVE]);

        $this->postJson(route('password.update'), [
            'token' => Password::broker()->createToken($user),
            'email' => $user->email,
            'password' => 'NewPassword123',
            'password_confirmation' => 'NewPassword123',
        ])->assertOk();

        $this->assertSame(User::STATUS_INACTIVE, $user->fresh()->status);

        $this->postJson(route('login.store'), ['email' => $user->email, 'password' => 'NewPassword123'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['email' => trans('auth.inactive')]);
        $this->assertGuest();
    }
}
