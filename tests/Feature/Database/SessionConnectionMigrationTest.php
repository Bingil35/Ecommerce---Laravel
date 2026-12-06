<?php

namespace Tests\Feature\Database;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * Rollback migration sessions trên session.connection chỉ được xóa bảng do chính nó tạo.
 */
class SessionConnectionMigrationTest extends TestCase
{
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
    }

    protected function tearDown(): void
    {
        DB::purge(self::SESSION_CONNECTION);

        parent::tearDown();
    }

    public function test_rollback_drops_the_sessions_table_it_created(): void
    {
        $migration = $this->migration();
        $schema = Schema::connection(self::SESSION_CONNECTION);

        $migration->up();
        $this->assertTrue($schema->hasTable('sessions'));

        $migration->down();
        $this->assertFalse($schema->hasTable('sessions'));
    }

    public function test_rollback_keeps_a_pre_existing_sessions_table(): void
    {
        $schema = Schema::connection(self::SESSION_CONNECTION);
        $schema->create('sessions', function (Blueprint $table) {
            $table->string('id')->primary();
            $table->longText('payload');
            $table->integer('last_activity');
        });
        DB::connection(self::SESSION_CONNECTION)->table('sessions')->insert([
            'id' => 'existing', 'payload' => '', 'last_activity' => 0,
        ]);

        $migration = $this->migration();
        $migration->up();
        $migration->down();

        $this->assertTrue($schema->hasTable('sessions'));
        $this->assertSame(1, DB::connection(self::SESSION_CONNECTION)->table('sessions')->count());
    }

    public function test_rollback_drops_the_created_table_even_if_session_table_config_changed(): void
    {
        $schema = Schema::connection(self::SESSION_CONNECTION);
        config(['session.table' => 'sessions']);

        $migration = $this->migration();
        $migration->up();

        $schema->create('app_sessions', function (Blueprint $table) {
            $table->string('id')->primary();
        });
        config(['session.table' => 'app_sessions']);

        $migration->down();

        $this->assertFalse($schema->hasTable('sessions'));
        $this->assertTrue($schema->hasTable('app_sessions'));
        $this->assertFalse($schema->hasTable('sessions_created_by_session_connection_migration'));
    }

    public function test_rollback_with_legacy_marker_drops_no_session_table(): void
    {
        $schema = Schema::connection(self::SESSION_CONNECTION);
        $schema->create('sessions', function (Blueprint $table) {
            $table->string('id')->primary();
        });
        $schema->create('sessions_created_by_session_connection_migration', function (Blueprint $table) {
            $table->id();
        });

        $this->migration()->down();

        $this->assertTrue($schema->hasTable('sessions'));
        $this->assertFalse($schema->hasTable('sessions_created_by_session_connection_migration'));
    }

    private function migration(): object
    {
        return require database_path('migrations/2026_12_06_090351_create_sessions_table_on_session_connection.php');
    }
}
