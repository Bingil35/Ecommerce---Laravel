<?php

namespace Tests\Feature\Settings;

use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Tests\TestCase;

class AccountSecuritySessionTest extends TestCase
{
    use RefreshDatabase;

    private const SESSION_CONNECTION = 'account_security_sessions';

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('public');
        config([
            'database.connections.'.self::SESSION_CONNECTION => [
                'driver' => 'sqlite',
                'database' => ':memory:',
                'prefix' => '',
                'foreign_key_constraints' => false,
            ],
        ]);
    }

    protected function tearDown(): void
    {
        DB::purge(self::SESSION_CONNECTION);

        parent::tearDown();
    }

    #[DataProvider('sessionStores')]
    public function test_password_changes_preserve_the_current_session_and_only_revoke_the_accounts_other_sessions(?string $connection, string $table): void
    {
        $this->configureSessionStore($connection, $table);
        $user = User::factory()->create();
        $other = User::factory()->create();
        $currentId = $this->startLogin($user);
        $this->insertSession($connection, $table, 'old-device', $user->id);
        $this->insertSession($connection, $table, 'other-user', $other->id);
        $this->insertSession($connection, $table, 'guest-session', null);
        $this->insertDecoySession($connection, $table, $user->id);

        $this->from(route('security.edit'))->put(route('user-password.update'), $this->passwordInput())
            ->assertSessionHasNoErrors()->assertRedirect(route('security.edit'));

        $this->assertDatabaseHas($table, ['id' => $currentId, 'user_id' => $user->id], $connection);
        $this->assertDatabaseMissing($table, ['id' => 'old-device'], $connection);
        $this->assertDatabaseHas($table, ['id' => 'other-user', 'user_id' => $other->id], $connection);
        $this->assertDatabaseHas($table, ['id' => 'guest-session', 'user_id' => null], $connection);
        $this->assertDecoySurvives($connection, $table);

        // Đọc lại đăng nhập từ session đã lưu thay vì user được cache trong guard.
        Auth::forgetGuards();
        $this->get(route('profile.edit'))->assertOk();
        $this->assertAuthenticatedAs($user);
    }

    #[DataProvider('sessionStores')]
    public function test_account_deletion_removes_all_its_sessions_without_affecting_other_users(?string $connection, string $table): void
    {
        $this->configureSessionStore($connection, $table);
        $user = User::factory()->create();
        $other = User::factory()->create();
        $this->startLogin($user);
        $this->insertSession($connection, $table, 'old-device', $user->id);
        $this->insertSession($connection, $table, 'other-user', $other->id);
        $this->insertSession($connection, $table, 'guest-session', null);
        $this->insertDecoySession($connection, $table, $user->id);

        $this->delete(route('profile.destroy'), ['password' => 'password'])->assertRedirect(route('home'));

        $this->assertGuest();
        $this->assertDatabaseMissing('users', ['id' => $user->id]);
        $this->assertSame(0, DB::connection($connection)->table($table)->where('user_id', $user->id)->count());
        $this->assertDatabaseHas($table, ['id' => 'other-user', 'user_id' => $other->id], $connection);
        $this->assertDatabaseHas($table, ['id' => 'guest-session', 'user_id' => null], $connection);
        $this->assertDecoySurvives($connection, $table);
    }

    #[DataProvider('sessionStores')]
    public function test_session_storage_failure_rolls_back_password_changes(?string $connection, string $table): void
    {
        $this->configureSessionStore($connection, $table);
        $user = User::factory()->create();
        $credentials = $user->only(['password', 'remember_token']);
        $this->startLogin($user);
        $this->insertSession($connection, $table, 'old-device', $user->id);
        $this->failSessionDeletion($connection, $table);

        $this->put(route('user-password.update'), $this->passwordInput())->assertServerError();

        $this->assertSame($credentials, $user->refresh()->only(['password', 'remember_token']));
        $this->assertAuthenticatedAs($user);
        $this->assertDatabaseHas($table, ['id' => 'old-device'], $connection);
    }

    #[DataProvider('sessionStores')]
    public function test_session_storage_failure_rolls_back_account_deletion(?string $connection, string $table): void
    {
        $this->configureSessionStore($connection, $table);
        $user = User::factory()->create();
        $this->startLogin($user);
        $this->insertSession($connection, $table, 'old-device', $user->id);
        $this->failSessionDeletion($connection, $table);

        $this->delete(route('profile.destroy'), ['password' => 'password'])->assertServerError();

        $this->assertAuthenticatedAs(User::findOrFail($user->id));
        $this->assertDatabaseHas('users', ['id' => $user->id]);
        $this->assertDatabaseHas($table, ['id' => 'old-device'], $connection);
    }

    /** @return array<string, array{string|null, string}> */
    public static function sessionStores(): array
    {
        return [
            'default connection' => [null, 'sessions'],
            'separate connection' => [self::SESSION_CONNECTION, 'sessions'],
            'custom session table' => [self::SESSION_CONNECTION, 'account_sessions'],
        ];
    }

    private function configureSessionStore(?string $connection, string $table): void
    {
        if ($connection !== null) {
            Schema::connection($connection)->create($table, function (Blueprint $blueprint): void {
                $blueprint->string('id')->primary();
                $blueprint->foreignId('user_id')->nullable()->index();
                $blueprint->string('ip_address', 45)->nullable();
                $blueprint->text('user_agent')->nullable();
                $blueprint->longText('payload');
                $blueprint->integer('last_activity')->index();
            });
        }

        config(['session.driver' => 'database', 'session.connection' => $connection, 'session.table' => $table]);
    }

    private function startLogin(User $user): string
    {
        $this->actingAs($user);
        $this->withSession([Auth::getName() => $user->id, 'auth.password_confirmed_at' => time()]);
        $session = $this->app['session']->driver();
        $session->save();
        $this->withCookie($session->getName(), $session->getId());

        return $session->getId();
    }

    private function insertSession(?string $connection, string $table, string $id, ?int $userId): void
    {
        DB::connection($connection)->table($table)->insert([
            'id' => $id,
            'user_id' => $userId,
            'ip_address' => '127.0.0.1',
            'user_agent' => 'phpunit',
            'payload' => '',
            'last_activity' => now()->getTimestamp(),
        ]);
    }

    private function insertDecoySession(?string $connection, string $table, int $userId): void
    {
        if ($connection !== null || $table !== 'sessions') {
            $this->insertSession(null, 'sessions', 'decoy-default', $userId);
        }
    }

    private function assertDecoySurvives(?string $connection, string $table): void
    {
        if ($connection !== null || $table !== 'sessions') {
            $this->assertDatabaseHas('sessions', ['id' => 'decoy-default']);
        }
    }

    private function failSessionDeletion(?string $connection, string $table): void
    {
        DB::connection($connection)->beforeExecuting(function (string $sql) use ($table): void {
            if (str_starts_with($sql, 'delete from "'.$table.'"')) {
                throw new RuntimeException('Simulated session store failure.');
            }
        });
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
