<?php

use App\Models\User;
use App\Services\FlashSales\Campaigns;
use App\Services\Orders\Checkout;
use App\Services\Orders\CustomerReviews;
use App\Services\Orders\OrderLifecycle;
use App\Services\Points\DailyCheckIn;
use App\Services\Points\KalaPoints;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

require __DIR__.'/../../vendor/autoload.php';
$app = require __DIR__.'/../../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();
$input = json_decode($argv[1], true, flags: JSON_THROW_ON_ERROR);
file_put_contents($input['ready'], 'ready');
$deadline = microtime(true) + 15;
while (! is_file($input['start']) && microtime(true) < $deadline) {
    usleep(10000);
}
if (! is_file($input['start'])) {
    throw new RuntimeException('Race barrier timed out.');
}
try {
    $result = 'accepted';
    $buyer = User::findOrFail($input['user']);
    if ($input['task'] === 'points') {
        app(KalaPoints::class)->record($buyer->id, -50, 'REDEEM', $input['reference'], 'Concurrent redemption');
    } elseif ($input['task'] === 'checkout') {
        app(Checkout::class)->place($buyer, $input['quote'], $input['key']);
    } elseif ($input['task'] === 'cancel') {
        app(OrderLifecycle::class)->transition($buyer, $input['suborder'], 'CANCELLED');
    } elseif ($input['task'] === 'approve') {
        app(Campaigns::class)->decide($buyer, $input['campaign'], 'submit', 1, null);
    } elseif ($input['task'] === 'review') {
        app(CustomerReviews::class)->moderate($buyer, $input['review'], 'APPROVED', null);
    } elseif ($input['task'] === 'daily-check-in') {
        $result = app(DailyCheckIn::class)->claim($buyer)['credited'] ? 'accepted' : 'already-claimed';
    }
    echo json_encode(['result' => $result], JSON_THROW_ON_ERROR);
} catch (ValidationException|HttpExceptionInterface $exception) {
    echo json_encode(['result' => 'rejected'], JSON_THROW_ON_ERROR);
} catch (Throwable $exception) {
    fwrite(STDERR, $exception::class.': '.$exception->getMessage());
    exit(1);
}
