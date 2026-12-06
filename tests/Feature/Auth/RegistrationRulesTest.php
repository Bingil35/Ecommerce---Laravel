<?php

namespace Tests\Feature\Auth;

use App\Models\Role;
use App\Models\User;
use App\Notifications\QueuedVerifyEmail;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;
use PHPUnit\Framework\Attributes\DataProvider;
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
            'terms' => true,
        ])->assertRedirect(route('dashboard', absolute: false));

        $user = User::where('email', 'khach.hang@example.test')->firstOrFail();

        $this->assertSame('Nguyễn Văn A', $user->name);
        $this->assertTrue($user->isActive());
        $this->assertFalse($user->hasVerifiedEmail());
        $this->assertSame(['CUSTOMER'], $user->roles()->pluck('name')->all());
        $this->assertAuthenticatedAs($user);
        Notification::assertSentTo($user, QueuedVerifyEmail::class);
    }

    public function test_customer_role_is_stored_in_user_roles_with_a_uuid_primary_key(): void
    {
        Notification::fake();

        $this->post(route('register.store'), [
            'name' => 'Khách hàng',
            'email' => 'uuid@example.test',
            'password' => 'Password123',
            'password_confirmation' => 'Password123',
            'terms' => true,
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
            'terms' => true,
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
                'terms' => true,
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
            'terms' => true,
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
            'terms' => true,
        ])->assertUnprocessable()->assertJsonValidationErrors([
            'password' => 'Trường mật khẩu phải chứa ít nhất một chữ hoa và một chữ thường.',
        ]);

        $this->postJson(route('register.store'), [
            'name' => 'Khách hàng',
            'email' => 'weak@example.test',
            'password' => 'Pass1',
            'password_confirmation' => 'Pass1',
            'terms' => true,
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
            'terms' => true,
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
            'terms' => true,
        ])->assertUnprocessable()->assertJsonValidationErrors([
            'email' => 'Email này đã được sử dụng.',
        ]);

        $this->assertSame(1, User::count());
    }

    public function test_inertia_requests_receive_errors_in_the_errors_bag(): void
    {
        $this->from(route('register'))
            ->post(route('register.store'), ['name' => '', 'email' => 'not-an-email', 'terms' => true])
            ->assertRedirect(route('register'))
            ->assertSessionHasErrors(['name', 'email', 'password']);
    }

    /**
     * @return array<string, array{0: array<string, mixed>}>
     */
    public static function rejectedTermsProvider(): array
    {
        return [
            'thiếu terms' => [[]],
            'terms = false' => [['terms' => false]],
            'terms = "0"' => [['terms' => '0']],
        ];
    }

    /**
     * @param  array<string, mixed>  $terms
     */
    #[DataProvider('rejectedTermsProvider')]
    public function test_registration_is_rejected_when_terms_are_not_accepted(array $terms): void
    {
        Notification::fake();

        $this->from(route('register'))
            ->post(route('register.store'), [
                'name' => 'Khách hàng',
                'email' => 'no-terms@example.test',
                'password' => 'Password123',
                'password_confirmation' => 'Password123',
                ...$terms,
            ])
            ->assertRedirect(route('register'))
            ->assertSessionHasErrors([
                'terms' => 'Bạn cần đồng ý với điều khoản sử dụng để tạo tài khoản.',
            ]);

        $this->assertDatabaseMissing('users', ['email' => 'no-terms@example.test']);
        $this->assertGuest();
    }

    public function test_accepting_terms_records_when_the_user_agreed(): void
    {
        Notification::fake();
        $this->freezeSecond();

        $this->post(route('register.store'), [
            'name' => 'Khách hàng',
            'email' => 'terms@example.test',
            'password' => 'Password123',
            'password_confirmation' => 'Password123',
            'terms' => true,
        ])->assertRedirect(route('dashboard', absolute: false));

        $user = User::where('email', 'terms@example.test')->firstOrFail();

        $this->assertNotNull($user->terms_accepted_at);
        $this->assertTrue($user->terms_accepted_at->equalTo(now()));
    }

    public function test_terms_page_is_public(): void
    {
        $this->assertGuest();

        $this->get(route('terms'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('legal/terms'));
    }
}
