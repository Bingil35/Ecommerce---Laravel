<?php

namespace Tests\Feature\ShopFollow;

use App\Models\Shop;
use App\Models\User;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\Process\Process;
use Tests\TestCase;

/**
 * Hai khách cùng theo dõi một shop trên hai tiến trình (hai kết nối): cả hai phải nhận 201 và
 * followers_count tăng đúng 2, không có request nào chết vì deadlock.
 *
 * Mặc định chạy trên một file SQLite riêng. Trường hợp MySQL/MariaDB (nơi deadlock do khóa khóa ngoại
 * xảy ra) chỉ chạy khi đặt TEST_MYSQL_DATABASE trỏ tới một database dành riêng cho test: database này
 * bị migrate:fresh. Có thể đặt thêm TEST_MYSQL_HOST, TEST_MYSQL_PORT, TEST_MYSQL_USERNAME, TEST_MYSQL_PASSWORD.
 */
class ShopFollowConcurrencyTest extends TestCase
{
    #[DataProvider('drivers')]
    public function test_concurrent_follows_of_one_shop_both_succeed(string $driver): void
    {
        $files = tempnam(sys_get_temp_dir(), 'shop-follow-');
        $start = $files.'.start';
        $ready = [$files.'.ready-0', $files.'.ready-1'];
        $barrier = [$files.'.barrier-0', $files.'.barrier-1'];
        $processes = [];
        $previous = DB::getDefaultConnection();
        [$connection, $env] = $this->connection($driver, $files);
        try {
            config(['database.connections.shop_follow_concurrency' => $connection]);
            DB::setDefaultConnection('shop_follow_concurrency');
            Artisan::call('migrate:fresh', ['--database' => 'shop_follow_concurrency', '--force' => true]);
            $shop = Shop::factory()->active()->create();
            $users = User::factory()->count(2)->create();

            foreach ([0, 1] as $index) {
                $input = ['user' => $users[$index]->id, 'shop' => $shop->id, 'database' => $connection['database'],
                    'ready' => $ready[$index], 'start' => $start, 'barrier' => $barrier[$index], 'other_barrier' => $barrier[1 - $index]];
                $process = new Process([PHP_BINARY, base_path('tests/Support/shop-follow-worker.php'), json_encode($input, JSON_THROW_ON_ERROR)], base_path(), [
                    'APP_ENV' => 'testing', 'APP_KEY' => 'base64:'.base64_encode(str_repeat('f', 32)), 'DB_URL' => '', ...$env,
                    'CACHE_STORE' => 'array', 'SESSION_DRIVER' => 'array', 'QUEUE_CONNECTION' => 'sync', 'MAIL_MAILER' => 'array',
                ], timeout: 25);
                $process->start();
                $processes[] = $process;
            }
            $deadline = microtime(true) + 15;
            while ((! is_file($ready[0]) || ! is_file($ready[1])) && microtime(true) < $deadline) {
                usleep(10000);
            }
            $this->assertFileExists($ready[0]);
            $this->assertFileExists($ready[1]);
            file_put_contents($start, 'start');

            foreach ($processes as $process) {
                $process->wait();
                $this->assertTrue($process->isSuccessful(), $process->getErrorOutput().$process->getOutput());
                $result = json_decode($process->getOutput(), true, flags: JSON_THROW_ON_ERROR);
                $this->assertSame(201, $result['status'], $result['error'] ?? '');
            }
            $this->assertSame(2, (int) DB::table('shops')->where('id', $shop->id)->value('followers_count'));
            $this->assertSame(2, DB::table('shopfollowers')->where('shop_id', $shop->id)->count());
        } finally {
            foreach ($processes as $process) {
                if ($process->isRunning()) {
                    $process->stop();
                }
            }
            DB::setDefaultConnection($previous);
            DB::purge('shop_follow_concurrency');
            foreach ([$start, ...$ready, ...$barrier, $files, $files.'-wal', $files.'-shm', $files.'-journal'] as $file) {
                if (is_file($file)) {
                    unlink($file);
                }
            }
        }
    }

    public static function drivers(): array
    {
        return ['sqlite' => ['sqlite'], 'mysql' => ['mysql']];
    }

    /**
     * Cấu hình kết nối cho tiến trình test và biến môi trường tương ứng cho worker.
     *
     * @return array{0: array<string, mixed>, 1: array<string, string>}
     */
    private function connection(string $driver, string $file): array
    {
        if ($driver === 'sqlite') {
            return [
                ['driver' => 'sqlite', 'database' => $file, 'prefix' => '', 'foreign_key_constraints' => true, 'busy_timeout' => 10000],
                ['DB_CONNECTION' => 'sqlite', 'DB_DATABASE' => $file],
            ];
        }
        $database = (string) getenv('TEST_MYSQL_DATABASE');
        if ($database === '') {
            $this->markTestSkipped('Đặt TEST_MYSQL_DATABASE (database riêng cho test) để chạy trên MySQL/MariaDB.');
        }
        $env = [
            'DB_CONNECTION' => 'mysql', 'DB_DATABASE' => $database,
            'DB_HOST' => getenv('TEST_MYSQL_HOST') ?: '127.0.0.1', 'DB_PORT' => getenv('TEST_MYSQL_PORT') ?: '3306',
            'DB_USERNAME' => getenv('TEST_MYSQL_USERNAME') ?: 'root', 'DB_PASSWORD' => getenv('TEST_MYSQL_PASSWORD') ?: '',
        ];

        return [[
            ...config('database.connections.mysql'), 'url' => null, 'database' => $database, 'host' => $env['DB_HOST'],
            'port' => $env['DB_PORT'], 'username' => $env['DB_USERNAME'], 'password' => $env['DB_PASSWORD'],
        ], $env];
    }
}
