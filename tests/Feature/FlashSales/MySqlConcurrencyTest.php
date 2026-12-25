<?php

namespace Tests\Feature\FlashSales;

use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;

class MySqlConcurrencyTest extends FlashConcurrencyTest
{
    protected function withRaceDatabase(callable $callback): void
    {
        if (DB::getDriverName() !== 'mysql') {
            $this->markTestSkipped('Requires a dedicated MySQL/InnoDB database ending in _testing.');
        }
        $database = DB::connection()->getDatabaseName();
        if (! str_ends_with($database, '_testing')) {
            throw new \RuntimeException('Refusing to reset a database whose name does not end in _testing.');
        }
        Artisan::call('migrate:fresh', ['--force' => true]);
        DB::statement('SET SESSION TRANSACTION ISOLATION LEVEL REPEATABLE READ');
        $callback($database);
    }
}
