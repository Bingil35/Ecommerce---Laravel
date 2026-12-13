<?php

use App\Models\User;
use App\Services\Vouchers\VoucherRedemption;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

require __DIR__.'/../../vendor/autoload.php';
$app = require __DIR__.'/../../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

if (! $app->environment('testing') || config('database.default') !== 'sqlite') {
    throw new RuntimeException('Voucher worker only runs against its isolated test database.');
}
$input = json_decode($argv[1], true, flags: JSON_THROW_ON_ERROR);
DB::statement('PRAGMA busy_timeout = 10000');
$buyer = User::findOrFail($input['buyer']);
file_put_contents($input['ready'], 'ready');
$deadline = microtime(true) + 15;
while (! is_file($input['start'])) {
    if (microtime(true) > $deadline) {
        throw new RuntimeException('Timed out waiting for the concurrent writer.');
    }
    usleep(10000);
}
try {
    $discount = app(VoucherRedemption::class)->redeemForCheckout($input['coupon'], $input['shop'], $buyer,
        $input['order'], $input['suborder'], '100.00');
    echo json_encode(['result' => 'redeemed', 'discount' => $discount], JSON_THROW_ON_ERROR);
} catch (ValidationException) {
    echo json_encode(['result' => 'unavailable'], JSON_THROW_ON_ERROR);
}
