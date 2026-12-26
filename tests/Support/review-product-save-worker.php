<?php

use App\Models\Shop;
use App\Models\User;
use App\Services\Admin\AccountShopManagement;
use App\Services\Catalog\ProductManagement;
use App\Services\Reviews\ProductReviews;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Database\Events\TransactionBeginning;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;

require __DIR__.'/../../vendor/autoload.php';
$app = require __DIR__.'/../../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

$input = json_decode($argv[1], true, flags: JSON_THROW_ON_ERROR);
if (! $app->environment('testing') || config('database.connections.'.config('database.default').'.database') !== $input['database']) {
    throw new RuntimeException('Review worker only runs against its isolated test database.');
}
$user = User::findOrFail($input['user']);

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

// Barrier ngay sau khóa đầu tiên: tính cả khóa khách để phát hiện khi thứ tự cũ (khách trước shop) quay lại.
// Hai luồng khóa ngược thứ tự thì cả hai cùng tới barrier, mỗi bên giữ một dòng bên kia cần: deadlock. Cùng thứ tự
// thì worker kia bị chặn ngay ở khóa shop nên không tới barrier; worker này hết giờ chờ rồi chạy tiếp.
$reached = false;
DB::listen(function (QueryExecuted $query) use (&$reached, $input, $waitFor): void {
    if ($reached || preg_match('/from `(users|shops|products|product_variants)`.* for update$/', $query->sql) !== 1) {
        return;
    }
    $reached = true;
    file_put_contents($input['barrier'], 'reached');
    $waitFor($input['other_barrier'], 1);
});
// Số lần giao dịch phải chạy: hơn 1 nghĩa là đã deadlock rồi chạy lại.
$attempts = 0;
Event::listen(TransactionBeginning::class, function (TransactionBeginning $event) use (&$attempts): void {
    if ($event->connection->transactionLevel() === 1) {
        $attempts++;
    }
});

file_put_contents($input['ready'], 'ready');
if (! $waitFor($input['start'], 15)) {
    throw new RuntimeException('Timed out waiting for the concurrent writer.');
}
try {
    match ($input['action']) {
        'review' => app(ProductReviews::class)->create($user, $input['suborder'], $input['variant'], 4, 'Ly đẹp.'),
        'save' => app(ProductManagement::class)->save(Shop::findOrFail($input['shop']), $user, $input['product'], $input['data']),
        'reply' => app(ProductReviews::class)->reply(Shop::findOrFail($input['shop']), $input['review'], 'Cảm ơn bạn!'),
        'moderate' => app(AccountShopManagement::class)->shopStatus($user, $input['shop'], 'PAUSED', $input['version'], null),
    };
    echo json_encode(['ok' => true, 'attempts' => $attempts], JSON_THROW_ON_ERROR);
} catch (Throwable $e) {
    // Exception lọt ra khỏi service thì request thật trả lỗi.
    echo json_encode(['ok' => false, 'attempts' => $attempts, 'error' => $e->getMessage()], JSON_THROW_ON_ERROR);
}
