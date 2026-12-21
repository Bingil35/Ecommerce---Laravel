<?php

use App\Models\User;
use App\Services\ShopFollow\ShopFollows;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Support\Facades\DB;

require __DIR__.'/../../vendor/autoload.php';
$app = require __DIR__.'/../../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

$input = json_decode($argv[1], true, flags: JSON_THROW_ON_ERROR);
if (! $app->environment('testing') || config('database.connections.'.config('database.default').'.database') !== $input['database']) {
    throw new RuntimeException('Shop follow worker only runs against its isolated test database.');
}
if (DB::getDriverName() === 'sqlite') {
    DB::statement('PRAGMA busy_timeout = 10000');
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

// Barrier sau câu lệnh đầu tiên trong transaction (chỉ ở lần chạy đầu): báo đã tới rồi đợi worker kia
// tối đa 1 giây. Không khóa shop trước thì cả hai cùng thêm dòng shopfollowers, cùng giữ khóa chia sẻ
// trên dòng shop rồi cùng chờ khóa ghi để tăng followers_count (deadlock cần tái hiện). Có khóa thì
// worker kia bị chặn ở câu khóa nên không tới barrier; worker này hết giờ chờ rồi chạy tiếp.
$reached = false;
DB::listen(function (QueryExecuted $query) use (&$reached, $input, $waitFor): void {
    if ($reached || DB::transactionLevel() === 0) {
        return;
    }
    $reached = true;
    file_put_contents($input['barrier'], 'reached');
    $waitFor($input['other_barrier'], 1);
});

file_put_contents($input['ready'], 'ready');
if (! $waitFor($input['start'], 15)) {
    throw new RuntimeException('Timed out waiting for the concurrent writer.');
}
try {
    $followed = app(ShopFollows::class)->follow($user, $input['shop']);
    // Cùng mã trạng thái ShopFollowController::follow trả về.
    echo json_encode(['status' => $followed ? 201 : 200], JSON_THROW_ON_ERROR);
} catch (Throwable $e) {
    // Exception lọt ra khỏi service thì request thật trả 500.
    echo json_encode(['status' => 500, 'error' => $e->getMessage()], JSON_THROW_ON_ERROR);
}
