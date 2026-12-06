<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * Phiên phải bị thu hồi trên kết nối session.connection, không phải kết nối mặc định.
 * Dùng một DB SQLite :memory: thứ hai làm "DB session" riêng.
 */
class SessionConnectionTest extends TestCase
{
    use RefreshDatabase;

    private const SESSION_CONNECTION = 'session_store';

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'database.connections.'.self::SESSION_CONNECTION => [
                'driver' => 'sqlite',
                'database' => ':memory:',
                'prefix' => '',
                'foreign_key_constraints' => false,
            ],
            'session.connection' => self::SESSION_CONNECTION,
        ]);

        Schema::connection(self::SESSION_CONNECTION)->create('sessions', function (Blueprint $table) {
            $table->string('id')->primary();
            $table->foreignId('user_id')->nullable()->index();
            $table->string('ip_address', 45)->nullable();
            $table->text('user_agent')->nullable();
            $table->longText('payload');
            $table->integer('last_activity')->index();
        });
    }

    protected function tearDown(): void
    {
        DB::purge(self::SESSION_CONNECTION);

        parent::tearDown();
    }

    public function test_resetting_the_password_terminates_sessions_on_the_session_connection(): void
    {
        $user = User::factory()->create();
        $other = User::factory()->create();

        $this->insertSession(self::SESSION_CONNECTION, 'victim-1', $user->id);
        $this->insertSession(self::SESSION_CONNECTION, 'victim-2', $user->id);
        $this->insertSession(self::SESSION_CONNECTION, 'bystander', $other->id);
        // Bản ghi "mồi" trên kết nối mặc định: nếu code xóa nhầm DB, test sẽ phát hiện.
        $this->insertSession(null, 'decoy-default', $user->id);

        $this->post(route('password.update'), [
            'token' => Password::broker()->createToken($user),
            'email' => $user->email,
            'password' => 'NewPassword123',
            'password_confirmation' => 'NewPassword123',
        ])->assertRedirect(route('login'));

        $this->assertSame(0, DB::connection(self::SESSION_CONNECTION)->table('sessions')->where('user_id', $user->id)->count());
        $this->assertDatabaseHas('sessions', ['id' => 'bystander'], self::SESSION_CONNECTION);
        $this->assertDatabaseHas('sessions', ['id' => 'decoy-default']);
    }

    public function test_locking_an_account_terminates_sessions_on_the_session_connection(): void
    {
        $user = User::factory()->create();
        $other = User::factory()->create();

        $this->insertSession(self::SESSION_CONNECTION, 's-user', $user->id);
        $this->insertSession(self::SESSION_CONNECTION, 's-other', $other->id);

        $user->lock(User::STATUS_SUSPENDED);

        $this->assertDatabaseMissing('sessions', ['id' => 's-user'], self::SESSION_CONNECTION);
        $this->assertDatabaseHas('sessions', ['id' => 's-other'], self::SESSION_CONNECTION);
    }

    private function insertSession(?string $connection, string $id, int $userId): void
    {
        DB::connection($connection)->table('sessions')->insert([
            'id' => $id,
            'user_id' => $userId,
            'ip_address' => '127.0.0.1',
            'user_agent' => 'phpunit',
            'payload' => '',
            'last_activity' => now()->getTimestamp(),
        ]);
    }
}
