<?php

namespace Tests\Feature\Orders;

use App\Models\User;
use App\Services\Points\KalaPoints;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Symfony\Component\Process\Process;
use Tests\Feature\Cart\Concerns\BuildsCart;
use Tests\TestCase;

class PointsConcurrencyTest extends TestCase
{
    use BuildsCart;

    public function test_independent_processes_credit_the_daily_reward_only_once(): void
    {
        $this->withRaceDatabase(function (string $database): void {
            $buyer = $this->customer();
            $outcomes = $this->race($database, [
                ['task' => 'daily-check-in', 'user' => $buyer->id],
                ['task' => 'daily-check-in', 'user' => $buyer->id],
            ]);
            $this->assertSame(['accepted', 'already-claimed'], $outcomes);
            $this->assertSame(1, app(KalaPoints::class)->balance($buyer->id));
            $this->assertDatabaseCount('kala_daily_check_ins', 1);
            $this->assertDatabaseCount('kala_transactions', 1);
        });
    }

    public function test_independent_processes_cannot_spend_the_same_points(): void
    {
        $this->withRaceDatabase(function (string $database): void {
            $buyer = User::factory()->create();
            app(KalaPoints::class)->record($buyer->id, 50, 'TEST_CREDIT', 'opening', 'Test');
            $outcomes = $this->race($database, [
                ['task' => 'points', 'user' => $buyer->id, 'reference' => 'order-a'],
                ['task' => 'points', 'user' => $buyer->id, 'reference' => 'order-b'],
            ]);
            $this->assertSame(['accepted', 'rejected'], $outcomes);
            $this->assertSame(0, app(KalaPoints::class)->balance($buyer->id));
            $this->assertDatabaseCount('kala_transactions', 2);
        });
    }

    protected function withRaceDatabase(callable $callback): void
    {
        $database = tempnam(sys_get_temp_dir(), 'commerce-');
        $previous = DB::getDefaultConnection();
        try {
            config(['database.connections.commerce_race' => ['driver' => 'sqlite', 'database' => $database, 'prefix' => '',
                'foreign_key_constraints' => true, 'busy_timeout' => 10000]]);
            DB::setDefaultConnection('commerce_race');
            Artisan::call('migrate', ['--database' => 'commerce_race', '--force' => true]);
            $callback($database);
        } finally {
            DB::disconnect('commerce_race');
            DB::setDefaultConnection($previous);
            DB::purge('commerce_race');
            foreach ([$database, $database.'-wal', $database.'-shm', $database.'-journal'] as $path) {
                if (is_file($path)) {
                    unlink($path);
                }
            }
        }
    }

    /** @param list<array<string, mixed>> $jobs
     * @return list<string>
     */
    protected function race(string $database, array $jobs): array
    {
        $start = $database.'.start';
        $processes = [];
        $ready = [];
        try {
            foreach ($jobs as $index => $job) {
                $ready[] = $path = $database.'.ready-'.$index;
                $input = $job + ['ready' => $path, 'start' => $start];
                $connection = DB::connection()->getConfig();
                $process = new Process([PHP_BINARY, base_path('tests/Support/commerce-worker.php'), json_encode($input, JSON_THROW_ON_ERROR)], base_path(), [
                    'APP_ENV' => 'testing', 'APP_KEY' => 'base64:'.base64_encode(str_repeat('c', 32)), 'DB_CONNECTION' => DB::getDriverName(), 'DB_DATABASE' => $database, 'DB_URL' => '',
                    'DB_HOST' => $connection['host'] ?? '127.0.0.1', 'DB_PORT' => (string) ($connection['port'] ?? '3306'),
                    'DB_USERNAME' => $connection['username'] ?? '', 'DB_PASSWORD' => $connection['password'] ?? '',
                    'DB_BUSY_TIMEOUT' => '10000', 'CACHE_STORE' => 'array', 'SESSION_DRIVER' => 'array', 'QUEUE_CONNECTION' => 'sync', 'MAIL_MAILER' => 'array',
                ], timeout: 30);
                $process->start();
                $processes[] = $process;
            }
            $deadline = microtime(true) + 15;
            do {
                $allReady = count(array_filter($ready, 'is_file')) === count($jobs);
                if (! $allReady) {
                    usleep(10000);
                }
            } while (! $allReady && microtime(true) < $deadline);
            $this->assertTrue($allReady, 'Workers did not reach race barrier.');
            file_put_contents($start, 'start');
            $outcomes = [];
            foreach ($processes as $process) {
                $process->wait();
                $this->assertTrue($process->isSuccessful(), $process->getErrorOutput().$process->getOutput());
                $this->assertJson($process->getOutput(), $process->getErrorOutput().$process->getOutput());
                $outcomes[] = json_decode($process->getOutput(), true, flags: JSON_THROW_ON_ERROR)['result'];
            }
            sort($outcomes);

            return $outcomes;
        } finally {
            foreach ($processes as $process) {
                if ($process->isRunning()) {
                    $process->stop();
                }
            }
            foreach ([$start, ...$ready] as $path) {
                if (is_file($path)) {
                    unlink($path);
                }
            }
        }
    }
}
