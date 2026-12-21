<?php

namespace Tests\Feature\RecentlyViewed;

use App\Models\User;
use App\Services\RecentlyViewed\RecentlyViewedProducts;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\Process\Process;
use Tests\Feature\Public\Concerns\BuildsPublicCatalog;
use Tests\TestCase;

/**
 * Tài khoản đã đủ 50 mục, hai request (hai tiến trình, hai kết nối) cùng ghi hai sản phẩm khác nhau:
 * cả hai phải thành công và lịch sử vẫn đúng 50 mục, giữ cả hai sản phẩm mới.
 *
 * Mặc định chạy trên một file SQLite riêng. Trường hợp MySQL/MariaDB (nơi khóa dòng thực sự có tác dụng)
 * chỉ chạy khi đặt TEST_MYSQL_DATABASE trỏ tới một database dành riêng cho test: database này bị migrate:fresh.
 * Có thể đặt thêm TEST_MYSQL_HOST, TEST_MYSQL_PORT, TEST_MYSQL_USERNAME, TEST_MYSQL_PASSWORD.
 */
class RecentlyViewedConcurrencyTest extends TestCase
{
    use BuildsPublicCatalog;

    #[DataProvider('drivers')]
    public function test_concurrent_records_keep_the_history_at_the_limit(string $driver): void
    {
        $files = tempnam(sys_get_temp_dir(), 'recently-viewed-');
        $start = $files.'.start';
        $ready = [$files.'.ready-0', $files.'.ready-1'];
        $barrier = [$files.'.barrier-0', $files.'.barrier-1'];
        $processes = [];
        $previous = DB::getDefaultConnection();
        [$connection, $env] = $this->connection($driver, $files);
        try {
            config(['database.connections.recently_viewed_concurrency' => $connection]);
            DB::setDefaultConnection('recently_viewed_concurrency');
            Artisan::call('migrate:fresh', ['--database' => 'recently_viewed_concurrency', '--force' => true]);
            $shop = $this->openShop();
            $products = [];
            foreach (range(1, RecentlyViewedProducts::MAX_ITEMS + 2) as $i) {
                $products[$i] = $this->product($shop, "product-$i");
            }
            $user = User::factory()->create();
            $history = app(RecentlyViewedProducts::class);
            foreach (range(1, RecentlyViewedProducts::MAX_ITEMS) as $i) {
                Carbon::setTestNow(now()->subHour()->addSeconds($i));
                $history->record($user, $products[$i]);
                Carbon::setTestNow();
            }
            $new = [$products[RecentlyViewedProducts::MAX_ITEMS + 1], $products[RecentlyViewedProducts::MAX_ITEMS + 2]];

            foreach ([0, 1] as $index) {
                $input = ['user' => $user->id, 'product' => $new[$index], 'database' => $connection['database'],
                    'ready' => $ready[$index], 'start' => $start, 'barrier' => $barrier[$index], 'other_barrier' => $barrier[1 - $index]];
                $process = new Process([PHP_BINARY, base_path('tests/Support/recently-viewed-record-worker.php'), json_encode($input, JSON_THROW_ON_ERROR)], base_path(), [
                    'APP_ENV' => 'testing', 'APP_KEY' => 'base64:'.base64_encode(str_repeat('r', 32)), 'DB_URL' => '', ...$env,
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
                $this->assertSame(204, $result['status'], $result['error'] ?? '');
            }
            $kept = DB::table('recentlyviewedproduct')->where('user_id', $user->id)->pluck('product_id')->all();
            $this->assertCount(RecentlyViewedProducts::MAX_ITEMS, $kept);
            $this->assertContains($new[0], $kept);
            $this->assertContains($new[1], $kept);
            $this->assertNotContains($products[1], $kept);
            $this->assertNotContains($products[2], $kept);
        } finally {
            foreach ($processes as $process) {
                if ($process->isRunning()) {
                    $process->stop();
                }
            }
            Carbon::setTestNow();
            DB::setDefaultConnection($previous);
            DB::purge('recently_viewed_concurrency');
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
