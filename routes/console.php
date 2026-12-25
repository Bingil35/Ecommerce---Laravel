<?php

use App\Services\FlashSales\Campaigns;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('flash-sales:sync', function (): void {
    $this->info('Updated '.app(Campaigns::class)->sync().' campaigns.');
})->purpose('Synchronize Flash Sale display states');

Schedule::command('flash-sales:sync')->everyMinute()->withoutOverlapping();

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');
