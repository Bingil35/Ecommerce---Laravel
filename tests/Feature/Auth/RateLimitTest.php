<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class RateLimitTest extends TestCase
{
    use RefreshDatabase;

    public function test_login_is_limited_to_five_attempts_per_minute_per_email_and_ip(): void
    {
        $user = User::factory()->create();

        for ($i = 0; $i < 5; $i++) {
            $this->postJson(route('login.store'), ['email' => $user->email, 'password' => 'wrong'])
                ->assertUnprocessable();
        }

        $response = $this->postJson(route('login.store'), ['email' => $user->email, 'password' => 'password'])
            ->assertTooManyRequests()
            ->assertHeader('Retry-After')
            ->assertJsonPath('retry_after', fn ($seconds) => $seconds > 0 && $seconds <= 60)
            ->assertJsonValidationErrors('email');

        $this->assertStringStartsWith('Bạn đã thử quá nhiều lần.', $response->json('message'));
        $this->assertGuest();

        // Email khác từ cùng IP không bị ảnh hưởng.
        $this->postJson(route('login.store'), ['email' => 'other@example.test', 'password' => 'wrong'])
            ->assertUnprocessable();
    }

    public function test_inertia_login_lockout_uses_the_errors_bag_and_keeps_retry_after(): void
    {
        $user = User::factory()->create();

        for ($i = 0; $i < 5; $i++) {
            $this->from(route('login'))->post(route('login.store'), ['email' => $user->email, 'password' => 'wrong']);
        }

        $this->from(route('login'))
            ->withHeaders(['X-Inertia' => 'true'])
            ->post(route('login.store'), ['email' => $user->email, 'password' => 'wrong'])
            ->assertRedirect(route('login'))
            ->assertHeader('Retry-After')
            ->assertSessionHasErrors('email');

        // Frontend không đọc được Retry-After sau redirect nên số giây được gửi qua Inertia flash.
        $flash = session('inertia.flash_data');
        $this->assertSame('email', $flash['retry_after']['field'] ?? null);
        $this->assertGreaterThan(0, $flash['retry_after']['seconds'] ?? 0);
        $this->assertLessThanOrEqual(60, $flash['retry_after']['seconds']);
    }

    public function test_registration_is_limited_per_ip(): void
    {
        for ($i = 0; $i < 5; $i++) {
            $this->postJson(route('register.store'), ['email' => "bad{$i}", 'terms' => true])->assertUnprocessable();
        }

        $this->postJson(route('register.store'), ['email' => 'bad', 'terms' => true])
            ->assertTooManyRequests()
            ->assertHeader('Retry-After');
    }

    public function test_forgot_password_is_limited_per_email_and_ip(): void
    {
        Notification::fake();

        for ($i = 0; $i < 3; $i++) {
            $this->postJson(route('password.email'), ['email' => 'someone@example.test'])->assertOk();
        }

        $this->postJson(route('password.email'), ['email' => 'someone@example.test'])
            ->assertTooManyRequests()
            ->assertHeader('Retry-After')
            ->assertJsonValidationErrors('email');
    }

    public function test_resending_verification_email_is_limited_per_user(): void
    {
        Notification::fake();
        $user = User::factory()->unverified()->create();

        for ($i = 0; $i < 6; $i++) {
            $this->actingAs($user)->postJson(route('verification.send'))->assertAccepted();
        }

        $this->actingAs($user)->postJson(route('verification.send'))
            ->assertTooManyRequests()
            ->assertHeader('Retry-After');
    }
}
