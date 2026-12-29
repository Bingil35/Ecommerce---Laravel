<?php

use App\Http\Controllers\CheckoutPageController;
use App\Models\User;
use Illuminate\Cache\Events\CacheHit;
use Illuminate\Cache\Events\CacheMissed;
use Illuminate\Contracts\Http\Kernel;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;

require __DIR__.'/../../vendor/autoload.php';
$app = require __DIR__.'/../../bootstrap/app.php';
$kernel = $app->make(Kernel::class);
$kernel->bootstrap();

$input = json_decode($argv[1], true, flags: JSON_THROW_ON_ERROR);
if (! $app->environment('testing') || config('database.connections.'.config('database.default').'.database') !== $input['database']) {
    throw new RuntimeException('Checkout select worker only runs against its isolated test database.');
}
DB::statement('PRAGMA busy_timeout = 10000');
$request = Request::create('/checkout', 'POST', ['items' => $input['items'], 'coupons' => $input['coupons']]);
$app->instance('request', $request);
Auth::guard('web')->setUser(User::findOrFail($input['user']));

/** Chờ file xuất hiện, quá hạn thì trả false. */
$waitFor = function (string $file, float $seconds): bool {
    $deadline = microtime(true) + $seconds;
    while (! is_file($file)) {
        if (microtime(true) > $deadline) {
            return false;
        }
        usleep(5000);
    }

    return true;
};

// Barrier ngay sau khi đọc danh sách lựa chọn, trước khi ghi lại: báo đã đọc rồi đợi worker kia tối đa 1 giây.
// Không có khóa thì cả hai cùng đọc danh sách cũ và lần ghi sau xóa mất lựa chọn của lần ghi trước. Có khóa thì
// worker kia còn đang chờ khóa nên không tới được barrier; worker này hết giờ chờ, ghi xong rồi mới nhả khóa.
$reached = false;
Event::listen([CacheMissed::class, CacheHit::class], function (CacheMissed|CacheHit $event) use (&$reached, $input, $waitFor): void {
    if ($reached || $event->key !== CheckoutPageController::SELECTIONS.$input['user']) {
        return;
    }
    $reached = true;
    file_put_contents($input['barrier'], 'reached');
    $waitFor($input['other_barrier'], 1);
});

file_put_contents($input['ready'], 'ready');
if (! $waitFor($input['start'], 15)) {
    throw new RuntimeException('Timed out waiting for the concurrent request.');
}
$response = $kernel->handle($request);
echo json_encode(['status' => $response->getStatusCode(), 'location' => $response->headers->get('Location')], JSON_THROW_ON_ERROR);
