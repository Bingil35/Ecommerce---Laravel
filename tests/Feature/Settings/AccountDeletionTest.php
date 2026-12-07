<?php

namespace Tests\Feature\Settings;

use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Filesystem\FilesystemAdapter;
use Illuminate\Filesystem\LocalFilesystemAdapter;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Mockery;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Tests\TestCase;

class AccountDeletionTest extends TestCase
{
    use RefreshDatabase;

    private LocalFilesystemAdapter $publicDisk;

    protected function setUp(): void
    {
        parent::setUp();

        $this->publicDisk = Storage::fake('public');
    }

    public function test_deleting_an_account_removes_its_avatar_and_invalidates_the_current_login(): void
    {
        $user = User::factory()->create();
        $path = $this->existingAvatar($user);
        $other = User::factory()->create();
        $otherPath = $this->existingAvatar($other);

        $this->actingAs($user)
            ->withSession(['_token' => 'old-csrf-token', 'auth.password_confirmed_at' => time()])
            ->delete(route('profile.destroy'), ['password' => 'password'])
            ->assertRedirect(route('home'))
            ->assertSessionHasNoErrors()
            ->assertSessionMissing('auth.password_confirmed_at');

        $this->assertGuest();
        $this->assertNotSame('old-csrf-token', session()->token());
        // Tài khoản có remember_token không được tạo lại khi đăng xuất sau khi xóa.
        $this->assertDatabaseMissing('users', ['id' => $user->id]);
        $this->assertDatabaseHas('users', ['id' => $other->id]);
        $this->publicDisk->assertMissing($path);
        $this->publicDisk->assertExists($otherPath);
    }

    public function test_accounts_without_an_avatar_can_still_be_deleted(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->delete(route('profile.destroy'), ['password' => 'password'])
            ->assertRedirect(route('home'));

        $this->assertGuest();
        $this->assertDatabaseMissing('users', ['id' => $user->id]);
    }

    public function test_deletion_uses_the_latest_avatar_instead_of_the_stale_authenticated_user(): void
    {
        $user = User::factory()->create();
        $previousPath = $this->existingAvatar($user);
        $previousUrl = $this->publicDisk->url($previousPath);
        $user->forceFill(['avatar_url' => $previousUrl])->save();
        $this->actingAs($user);

        // Mô phỏng yêu cầu khác thay ảnh sau khi yêu cầu xóa đã xác thực người dùng.
        $latestPath = 'avatars/'.$user->id.'/latest.png';
        $this->publicDisk->put($latestPath, 'latest avatar');
        User::whereKey($user->id)->update(['avatar_url' => $this->publicDisk->url($latestPath)]);
        $this->publicDisk->delete($previousPath);
        $this->assertSame($previousUrl, $user->getRawOriginal('avatar_url'));

        $this->delete(route('profile.destroy'), ['password' => 'password'])->assertRedirect(route('home'));

        $this->assertDatabaseMissing('users', ['id' => $user->id]);
        $this->publicDisk->assertMissing($latestPath);
        $this->assertSame([], $this->publicDisk->allFiles());
    }

    public function test_deleting_an_account_cleans_up_a_legacy_avatar_after_the_app_url_changes(): void
    {
        $this->publicDisk = Storage::fake('public', ['url' => 'https://new-app.test/storage']);
        $user = User::factory()->create();
        $path = $this->existingAvatar($user);
        $user->forceFill(['avatar_url' => 'https://old-app.test/old-shop/storage/'.$path])->save();

        $this->actingAs($user)->delete(route('profile.destroy'), ['password' => 'password'])
            ->assertRedirect(route('home'));

        $this->assertDatabaseMissing('users', ['id' => $user->id]);
        $this->publicDisk->assertMissing($path);
    }

    #[DataProvider('outerTransactionOutcomes')]
    public function test_avatar_cleanup_waits_for_the_account_deletion_to_commit(bool $commit): void
    {
        $user = User::factory()->create();
        $path = $this->existingAvatar($user);
        $connection = $user->getConnection();
        $originalLevel = $connection->transactionLevel();
        $user->forceFill(['avatar_url' => $this->publicDisk->url($path)])->save();
        $connection->beginTransaction();

        try {
            $this->actingAs($user)->delete(route('profile.destroy'), ['password' => 'password'])
                ->assertRedirect(route('home'));

            $this->assertDatabaseMissing('users', ['id' => $user->id]);
            $this->publicDisk->assertExists($path);

            if ($commit) {
                $connection->commit();
                $this->publicDisk->assertMissing($path);
                $this->assertDatabaseMissing('users', ['id' => $user->id]);
            } else {
                $connection->rollBack();
                $this->publicDisk->assertExists($path);
                $this->assertDatabaseHas('users', ['id' => $user->id]);
            }
        } finally {
            if ($connection->transactionLevel() > $originalLevel) {
                $connection->rollBack($originalLevel);
            }
        }
    }

    /** @return array<string, array{bool}> */
    public static function outerTransactionOutcomes(): array
    {
        return ['commit' => [true], 'rollback' => [false]];
    }

    public function test_an_avatar_path_cannot_escape_into_another_users_directory_during_deletion(): void
    {
        $other = User::factory()->create();
        $otherPath = $this->existingAvatar($other);
        $user = User::factory()->create();
        $user->forceFill(['avatar_url' => 'avatars/'.$user->id.'/../'.$other->id.'/avatar.png'])->save();

        $this->actingAs($user)->delete(route('profile.destroy'), ['password' => 'password'])
            ->assertRedirect(route('home'));

        $this->publicDisk->assertExists($otherPath);
        $this->assertDatabaseHas('users', ['id' => $other->id]);
    }

    public function test_submitted_user_ids_cannot_delete_another_account(): void
    {
        $user = User::factory()->create();
        $other = User::factory()->create();
        $otherPath = $this->existingAvatar($other);

        $this->actingAs($user)->delete(route('profile.destroy'), [
            'password' => 'password',
            'id' => $other->id,
            'user_id' => $other->id,
        ])->assertRedirect(route('home'));

        $this->assertDatabaseMissing('users', ['id' => $user->id]);
        $this->assertDatabaseHas('users', ['id' => $other->id]);
        $this->publicDisk->assertExists($otherPath);
    }

    #[DataProvider('invalidPasswords')]
    public function test_invalid_confirmation_preserves_the_account_and_avatar(?string $password): void
    {
        $user = User::factory()->create();
        $path = $this->existingAvatar($user);

        $this->actingAs($user)->deleteJson(route('profile.destroy'), ['password' => $password])
            ->assertUnprocessable()->assertJsonValidationErrors('password');

        $this->assertAuthenticatedAs($user);
        $this->assertDatabaseHas('users', ['id' => $user->id]);
        $this->publicDisk->assertExists($path);
    }

    /** @return array<string, array{string|null}> */
    public static function invalidPasswords(): array
    {
        return [
            'wrong password' => ['wrong-password'],
            'empty password' => [''],
            'missing password' => [null],
        ];
    }

    public function test_guests_cannot_delete_accounts(): void
    {
        $user = User::factory()->create();
        $path = $this->existingAvatar($user);

        $this->delete(route('profile.destroy'), ['password' => 'password'])->assertRedirect(route('login'));

        $this->assertDatabaseHas('users', ['id' => $user->id]);
        $this->publicDisk->assertExists($path);
    }

    public function test_email_verification_is_required_to_delete_an_account(): void
    {
        $user = User::factory()->unverified()->create();
        $path = $this->existingAvatar($user);

        $this->actingAs($user)->delete(route('profile.destroy'), ['password' => 'password'])
            ->assertRedirect(route('verification.notice'));

        $this->assertDatabaseHas('users', ['id' => $user->id]);
        $this->publicDisk->assertExists($path);
    }

    #[DataProvider('lockedStatuses')]
    public function test_locked_accounts_cannot_delete_themselves(string $status): void
    {
        $user = User::factory()->create(['status' => $status]);
        $path = $this->existingAvatar($user);

        $this->actingAs($user)->deleteJson(route('profile.destroy'), ['password' => 'password'])->assertForbidden();

        $this->assertDatabaseHas('users', ['id' => $user->id]);
        $this->publicDisk->assertExists($path);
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

    public function test_a_cancelled_deletion_preserves_the_account_avatar_and_login(): void
    {
        $user = User::factory()->create();
        $path = $this->existingAvatar($user);
        User::deleting(fn (): bool => false);

        $this->actingAs($user)->delete(route('profile.destroy'), ['password' => 'password'])->assertServerError();

        $this->assertAuthenticatedAs($user);
        $this->assertDatabaseHas('users', ['id' => $user->id]);
        $this->publicDisk->assertExists($path);
    }

    public function test_a_database_failure_restores_the_account_and_roles_without_removing_the_avatar(): void
    {
        $user = User::factory()->create();
        $user->assignRole('CUSTOMER');
        $roleId = $user->roles()->sole()->id;
        $path = $this->existingAvatar($user);
        User::deleted(function (): void {
            throw new RuntimeException('Simulated account deletion failure.');
        });

        $this->actingAs($user)->delete(route('profile.destroy'), ['password' => 'password'])->assertServerError();

        $this->assertAuthenticatedAs(User::findOrFail($user->id));
        $this->assertDatabaseHas('users', ['id' => $user->id]);
        $this->assertDatabaseHas('user_roles', ['user_id' => $user->id, 'role_id' => $roleId]);
        $this->publicDisk->assertExists($path);
    }

    public function test_an_avatar_url_cannot_be_used_to_delete_another_users_file(): void
    {
        $other = User::factory()->create();
        $otherPath = $this->existingAvatar($other);
        $user = User::factory()->create();
        $user->forceFill(['avatar_url' => $other->getRawOriginal('avatar_url')])->save();

        $this->actingAs($user)->delete(route('profile.destroy'), ['password' => 'password'])->assertRedirect(route('home'));

        $this->publicDisk->assertExists($otherPath);
        $this->assertDatabaseHas('users', ['id' => $other->id]);
    }

    public function test_external_avatar_urls_do_not_authorize_deleting_a_local_file_with_the_same_name(): void
    {
        $user = User::factory()->create();
        $path = $this->existingAvatar($user);
        $user->forceFill(['avatar_url' => 'https://example.test/avatar.png'])->save();

        $this->actingAs($user)->delete(route('profile.destroy'), ['password' => 'password'])->assertRedirect(route('home'));

        $this->publicDisk->assertExists($path);
    }

    #[DataProvider('storageFailures')]
    public function test_avatar_cleanup_failures_do_not_misrepresent_a_deleted_account(bool $throws): void
    {
        $user = User::factory()->create();
        $path = $this->existingAvatar($user);
        $failingDisk = Mockery::mock(FilesystemAdapter::class);
        $deletion = $failingDisk->shouldReceive('delete')->with($path)->once();
        if ($throws) {
            $deletion->andThrow(new RuntimeException('Simulated storage outage.'));
        } else {
            $deletion->andReturn(false);
        }
        Storage::shouldReceive('disk')->with('public')->andReturn($failingDisk);

        $this->actingAs($user)->delete(route('profile.destroy'), ['password' => 'password'])
            ->assertRedirect(route('home'))
            ->assertSessionHas('inertia.flash_data.toast.type', 'warning');

        $this->assertGuest();
        $this->assertDatabaseMissing('users', ['id' => $user->id]);
        $this->publicDisk->assertExists($path);
    }

    /** @return array<string, array{bool}> */
    public static function storageFailures(): array
    {
        return ['false return value' => [false], 'exception' => [true]];
    }

    private function existingAvatar(User $user): string
    {
        // Bổ sung cột chỉ trong DB test để kiểm tra tích hợp với phần hồ sơ.
        if (! Schema::hasColumn('users', 'avatar_url')) {
            Schema::table('users', fn (Blueprint $table) => $table->text('avatar_url')->nullable());
        }

        $path = 'avatars/'.$user->id.'/avatar.png';
        $this->publicDisk->put($path, 'test avatar');
        $user->forceFill(['avatar_url' => $path])->save();

        return $path;
    }
}
