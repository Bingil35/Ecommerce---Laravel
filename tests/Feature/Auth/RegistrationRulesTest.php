<?php

namespace Tests\Feature\Auth;

use App\Models\Role;
use App\Models\User;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use RuntimeException;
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

    public function test_customer_role_is_stored_in_user_roles_with_a_uuid_primary_key(): void
    {
        Notification::fake();

        $this->post(route('register.store'), [
            'name' => 'Khách hàng',
            'email' => 'uuid@example.test',
            'password' => 'Password123',
            'password_confirmation' => 'Password123',
        ]);

        $user = User::where('email', 'uuid@example.test')->firstOrFail();
        $rows = DB::table('user_roles')->where('user_id', $user->id)->get();

        $this->assertCount(1, $rows);
        $this->assertTrue(Str::isUuid($rows[0]->id));
        $this->assertSame(Role::where('name', 'CUSTOMER')->value('id'), (int) $rows[0]->role_id);
    }

    public function test_registration_creates_the_customer_role_when_it_is_missing(): void
    {
        Notification::fake();
        $this->assertSame(0, Role::count());

        $this->post(route('register.store'), [
            'name' => 'Khách hàng',
            'email' => 'first@example.test',
            'password' => 'Password123',
            'password_confirmation' => 'Password123',
        ]);

        $this->assertSame(['CUSTOMER'], Role::pluck('name')->all());
        $this->assertTrue(User::where('email', 'first@example.test')->firstOrFail()->hasRole('CUSTOMER'));
    }

    public function test_user_and_role_assignment_are_rolled_back_together(): void
    {
        Notification::fake();
        // Không tạo được vai trò -> assignRole thất bại -> user cũng không được lưu.
        Role::creating(fn () => throw new RuntimeException('roles unavailable'));
        $this->withoutExceptionHandling();

        try {
            $this->post(route('register.store'), [
                'name' => 'Khách hàng',
                'email' => 'rollback@example.test',
                'password' => 'Password123',
                'password_confirmation' => 'Password123',
            ]);
            $this->fail('Đăng ký lẽ ra phải thất bại.');
        } catch (RuntimeException $e) {
            $this->assertSame('roles unavailable', $e->getMessage());
        }

        $this->assertDatabaseMissing('users', ['email' => 'rollback@example.test']);
        $this->assertSame(0, DB::table('user_roles')->count());
    }

    public function test_the_same_role_cannot_be_assigned_twice(): void
    {
        $user = User::factory()->create();
        $user->assignRole('CUSTOMER');
        $user->assignRole('CUSTOMER');

        $this->assertSame(1, DB::table('user_roles')->where('user_id', $user->id)->count());

        $this->expectException(QueryException::class);
        DB::table('user_roles')->insert([
            'id' => (string) Str::uuid(),
            'user_id' => $user->id,
            'role_id' => Role::where('name', 'CUSTOMER')->value('id'),
        ]);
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
