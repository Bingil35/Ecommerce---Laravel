<?php

namespace Tests\Feature\Wishlist;

use App\Models\User;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Symfony\Component\Process\Process;
use Tests\Feature\Public\Concerns\BuildsPublicCatalog;
use Tests\TestCase;

/**
 * Hai request thêm cùng một sản phẩm của cùng một khách chạy đồng thời trên hai kết nối SQLite
 * (hai tiến trình) phải cùng thành công: một 201, một 200, và chỉ có một dòng wishlist/wishlistitem.
 */
class WishlistConcurrencyTest extends TestCase
{
    use BuildsPublicCatalog;

    public function test_concurrent_adds_of_the_same_product_both_succeed_with_one_row(): void
    {
        $database = tempnam(sys_get_temp_dir(), 'wishlist-');
        $start = $database.'.start';
        $ready = [$database.'.ready-0', $database.'.ready-1'];
        $barrier = [$database.'.barrier-0', $database.'.barrier-1'];
        $processes = [];
        $previous = DB::getDefaultConnection();
        try {
            config(['database.connections.wishlist_concurrency' => [
                'driver' => 'sqlite', 'database' => $database, 'prefix' => '', 'foreign_key_constraints' => true, 'busy_timeout' => 10000,
            ]]);
            DB::setDefaultConnection('wishlist_concurrency');
            Artisan::call('migrate', ['--database' => 'wishlist_concurrency', '--force' => true]);
            $product = $this->product($this->openShop(), 'race-product');
            $user = User::factory()->create();

            foreach ([0, 1] as $index) {
                $input = ['user' => $user->id, 'product' => $product, 'ready' => $ready[$index], 'start' => $start,
                    'barrier' => $barrier[$index], 'other_barrier' => $barrier[1 - $index]];
                $process = new Process([PHP_BINARY, base_path('tests/Support/wishlist-add-worker.php'), json_encode($input, JSON_THROW_ON_ERROR)], base_path(), [
                    'APP_ENV' => 'testing', 'APP_KEY' => 'base64:'.base64_encode(str_repeat('w', 32)),
                    'DB_CONNECTION' => 'sqlite', 'DB_DATABASE' => $database, 'DB_URL' => '',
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

            $statuses = [];
            foreach ($processes as $process) {
                $process->wait();
                $this->assertTrue($process->isSuccessful(), $process->getErrorOutput().$process->getOutput());
                $result = json_decode($process->getOutput(), true, flags: JSON_THROW_ON_ERROR);
                $this->assertNotSame(500, $result['status'], $result['error'] ?? '');
                $statuses[] = $result['status'];
            }
            sort($statuses);
            $this->assertSame([200, 201], $statuses);
            $this->assertDatabaseCount('wishlists', 1);
            $this->assertDatabaseCount('wishlistitems', 1);
            $this->assertDatabaseHas('wishlistitems', ['product_id' => $product]);
        } finally {
            foreach ($processes as $process) {
                if ($process->isRunning()) {
                    $process->stop();
                }
            }
            DB::setDefaultConnection($previous);
            DB::purge('wishlist_concurrency');
            foreach ([$start, ...$ready, ...$barrier, $database, $database.'-wal', $database.'-shm', $database.'-journal'] as $file) {
                if (is_file($file)) {
                    unlink($file);
                }
            }
        }
    }
}
