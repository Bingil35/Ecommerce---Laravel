<?php

namespace Tests\Feature\Vouchers;

use App\Models\Coupon;
use App\Models\Shop;
use App\Models\User;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\Process\Process;
use Tests\TestCase;

class VoucherConcurrencyTest extends TestCase
{
    #[DataProvider('requests')]
    public function test_independent_processes_cannot_exceed_quota_or_double_count_a_retry(bool $sameSuborder): void
    {
        $database = tempnam(sys_get_temp_dir(), 'voucher-');
        $start = $database.'.start';
        $ready = [$database.'.ready-0', $database.'.ready-1'];
        $processes = [];
        $previous = DB::getDefaultConnection();
        try {
            config(['database.connections.voucher_concurrency' => [
                'driver' => 'sqlite', 'database' => $database, 'prefix' => '', 'foreign_key_constraints' => true, 'busy_timeout' => 10000,
            ]]);
            DB::setDefaultConnection('voucher_concurrency');
            Artisan::call('migrate', ['--database' => 'voucher_concurrency', '--force' => true]);
            $shop = Shop::factory()->active()->create();
            $buyer = User::factory()->create();
            $coupon = Coupon::create(['shop_id' => $shop->id, 'scope' => 'SHOP', 'code' => 'LAST1',
                'discount_type' => 'PERCENTAGE', 'discount_value' => 10, 'usage_limit' => 1, 'status' => 'ACTIVE']);
            $order = (string) Str::uuid();
            $suborder = (string) Str::uuid();
            foreach ([0, 1] as $index) {
                $input = ['buyer' => $buyer->id, 'coupon' => $coupon->id, 'shop' => $shop->id, 'order' => $order,
                    'suborder' => $sameSuborder ? $suborder : (string) Str::uuid(), 'ready' => $ready[$index], 'start' => $start];
                $process = new Process([PHP_BINARY, base_path('tests/Support/voucher-redemption-worker.php'), json_encode($input, JSON_THROW_ON_ERROR)], base_path(), [
                    'APP_ENV' => 'testing', 'APP_KEY' => 'base64:'.base64_encode(str_repeat('v', 32)),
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
            $outcomes = [];
            foreach ($processes as $process) {
                $process->wait();
                $this->assertTrue($process->isSuccessful(), $process->getErrorOutput().$process->getOutput());
                $result = json_decode($process->getOutput(), true, flags: JSON_THROW_ON_ERROR);
                $outcomes[] = $result['result'];
                if ($result['result'] === 'redeemed') {
                    $this->assertSame('10.00', $result['discount']);
                }
            }
            sort($outcomes);
            $this->assertSame($sameSuborder ? ['redeemed', 'redeemed'] : ['redeemed', 'unavailable'], $outcomes);
            $this->assertSame(1, $coupon->refresh()->used_count);
            $this->assertDatabaseCount('couponredemtions', 1);
        } finally {
            foreach ($processes as $process) {
                if ($process->isRunning()) {
                    $process->stop();
                }
            }
            DB::setDefaultConnection($previous);
            DB::purge('voucher_concurrency');
            foreach ([$start, ...$ready, $database, $database.'-wal', $database.'-shm', $database.'-journal'] as $file) {
                if (is_file($file)) {
                    unlink($file);
                }
            }
        }
    }

    public static function requests(): array
    {
        return ['competing orders' => [false], 'same checkout retried' => [true]];
    }
}
