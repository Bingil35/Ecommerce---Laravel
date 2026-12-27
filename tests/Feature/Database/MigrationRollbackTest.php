<?php

namespace Tests\Feature\Database;

use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * Tạo mọi bảng, rollback hết rồi tạo lại (SCRUM-46): migrate:rollback và migrate:refresh phải chạy được tới bảng đầu tiên.
 *
 * Mặc định chạy trên một file SQLite riêng. MySQL/MariaDB chặt hơn (không cho xóa index mà khóa ngoại đang dùng) nên có
 * trường hợp riêng, chỉ chạy khi đặt TEST_MYSQL_DATABASE trỏ tới một database dành riêng cho test: database này bị
 * migrate:fresh. Có thể đặt thêm TEST_MYSQL_HOST, TEST_MYSQL_PORT, TEST_MYSQL_USERNAME, TEST_MYSQL_PASSWORD.
 */
class MigrationRollbackTest extends TestCase
{
    #[DataProvider('drivers')]
    public function test_every_migration_can_be_rolled_back_and_run_again(string $driver): void
    {
        $file = $driver === 'sqlite' ? (string) tempnam(sys_get_temp_dir(), 'rollback-') : null;
        $previous = DB::getDefaultConnection();
        try {
            config(['database.connections.rollback_check' => $this->connection($file)]);
            DB::setDefaultConnection('rollback_check');
            $options = ['--database' => 'rollback_check', '--force' => true];

            $this->assertSame(0, Artisan::call('migrate:fresh', $options));
            $tables = $this->tables();
            $this->assertContains('products', $tables);

            $this->assertSame(0, Artisan::call('migrate:reset', $options), Artisan::output());
            $this->assertSame(['migrations'], $this->tables());

            $this->assertSame(0, Artisan::call('migrate', $options), Artisan::output());
            $this->assertSame($tables, $this->tables());
        } finally {
            DB::setDefaultConnection($previous);
            DB::purge('rollback_check');
            if ($file !== null && is_file($file)) {
                unlink($file);
            }
        }
    }

    public static function drivers(): array
    {
        return ['sqlite' => ['sqlite'], 'mysql' => ['mysql']];
    }

    /** @return list<string> */
    private function tables(): array
    {
        $tables = Schema::getTableListing(DB::connection()->getDriverName() === 'sqlite' ? null : DB::getDatabaseName(), false);
        sort($tables);

        return $tables;
    }

    /** @return array<string, mixed> */
    private function connection(?string $file): array
    {
        if ($file !== null) {
            return ['driver' => 'sqlite', 'database' => $file, 'prefix' => '', 'foreign_key_constraints' => true];
        }
        $database = (string) getenv('TEST_MYSQL_DATABASE');
        if ($database === '') {
            $this->markTestSkipped('Đặt TEST_MYSQL_DATABASE (database riêng cho test) để chạy trên MySQL/MariaDB.');
        }

        return [
            ...config('database.connections.mysql'), 'url' => null, 'database' => $database,
            'host' => getenv('TEST_MYSQL_HOST') ?: '127.0.0.1', 'port' => getenv('TEST_MYSQL_PORT') ?: '3306',
            'username' => getenv('TEST_MYSQL_USERNAME') ?: 'root', 'password' => getenv('TEST_MYSQL_PASSWORD') ?: '',
        ];
    }
}
