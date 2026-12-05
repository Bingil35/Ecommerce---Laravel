<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class RegistrationRulesTest extends TestCase
{
    use RefreshDatabase;

    public function test_new_account_is_always_an_active_unverified_customer_whatever_the_client_sends(): void
    {
        Notification::fake();

        $this->post(route('register.store'), [
            'name' => '  Nguyễn Văn A  ',
            'email' => 'Khach.Hang@Example.test',
            'password' => 'Password123',
            'password_confirmation' => 'Password123',
            'role' => 'ADMIN',
            'roles' => ['ADMIN', 'SHOP_OWNER'],
            'status' => 'INACTIVE',
            'email_verified_at' => now()->toDateTimeString(),
        ])->assertRedirect(route('dashboard', absolute: false));

        $user = User::where('email', 'khach.hang@example.test')->firstOrFail();

        $this->assertSame('Nguyễn Văn A', $user->name);
        $this->assertTrue($user->isActive());
        $this->assertFalse($user->hasVerifiedEmail());
        $this->assertSame(['CUSTOMER'], $user->roles()->pluck('name')->all());
        $this->assertAuthenticatedAs($user);
        Notification::assertSentTo($user, VerifyEmail::class);
    }

    public function test_status_cannot_be_mass_assigned(): void
    {
        $user = User::factory()->create();

        $user->fill(['status' => 'BANNED', 'name' => 'Đổi tên'])->save();

        $this->assertSame('Đổi tên', $user->fresh()->name);
        $this->assertSame(User::STATUS_ACTIVE, $user->fresh()->status);
    }

    public function test_registration_returns_201_json_for_spa_clients(): void
    {
        $this->postJson(route('register.store'), [
            'name' => 'Khách hàng',
            'email' => 'json@example.test',
            'password' => 'Password123',
            'password_confirmation' => 'Password123',
        ])->assertCreated()->assertExactJson([
            'redirect' => '/dashboard',
            'email_verified' => false,
        ]);
    }

    public function test_weak_passwords_are_rejected_with_vietnamese_messages(): void
    {
        $this->postJson(route('register.store'), [
            'name' => 'Khách hàng',
            'email' => 'weak@example.test',
            'password' => 'password',
            'password_confirmation' => 'password',
        ])->assertUnprocessable()->assertJsonValidationErrors([
            'password' => 'Trường mật khẩu phải chứa ít nhất một chữ hoa và một chữ thường.',
        ]);

        $this->postJson(route('register.store'), [
            'name' => 'Khách hàng',
            'email' => 'weak@example.test',
            'password' => 'Pass1',
            'password_confirmation' => 'Pass1',
        ])->assertUnprocessable()->assertJsonValidationErrors([
            'password' => 'Trường mật khẩu phải có ít nhất 8 ký tự.',
        ]);

        $this->assertGuest();
    }

    public function test_required_fields_and_confirmation_are_validated_per_field(): void
    {
        $this->postJson(route('register.store'), [
            'password' => 'Password123',
            'password_confirmation' => 'Different123',
        ])->assertUnprocessable()->assertJsonValidationErrors([
            'name' => 'Vui lòng nhập họ tên.',
            'email' => 'Vui lòng nhập email.',
            'password' => 'Xác nhận mật khẩu không khớp.',
        ]);
    }

    public function test_email_must_be_unique_regardless_of_case(): void
    {
        User::factory()->create(['email' => 'taken@example.test']);

        $this->postJson(route('register.store'), [
            'name' => 'Khách hàng',
            'email' => 'TAKEN@example.test',
            'password' => 'Password123',
            'password_confirmation' => 'Password123',
        ])->assertUnprocessable()->assertJsonValidationErrors([
            'email' => 'Email này đã được sử dụng.',
        ]);

        $this->assertSame(1, User::count());
    }

    public function test_inertia_requests_receive_errors_in_the_errors_bag(): void
    {
        $this->from(route('register'))
            ->post(route('register.store'), ['name' => '', 'email' => 'not-an-email'])
            ->assertRedirect(route('register'))
            ->assertSessionHasErrors(['name', 'email', 'password']);
    }
}
