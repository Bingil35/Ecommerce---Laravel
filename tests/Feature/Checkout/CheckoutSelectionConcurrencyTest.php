<?php

namespace Tests\Feature\Checkout;

use App\Http\Controllers\CheckoutPageController;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use Symfony\Component\Process\Process;
use Tests\Feature\Cart\Concerns\BuildsCart;
use Tests\TestCase;

/**
 * Một khách bấm "Mua hàng" ở hai tab cùng lúc (hai tiến trình, cùng tài khoản): cả hai lựa chọn phải còn,
 * và mỗi URL mở đúng sản phẩm và voucher của lần bấm đó.
 *
 * Lựa chọn và khóa nằm ở cache, nên test dùng cache "database" như khi chạy thật, trên một file SQLite riêng.
 */
class CheckoutSelectionConcurrencyTest extends TestCase
{
    use BuildsCart;

    public function test_overlapping_selections_of_one_account_are_both_kept(): void
    {
        $files = tempnam(sys_get_temp_dir(), 'checkout-select-');
        $start = $files.'.start';
        $ready = [$files.'.ready-0', $files.'.ready-1'];
        $barrier = [$files.'.barrier-0', $files.'.barrier-1'];
        $processes = [];
        $previous = [DB::getDefaultConnection(), Cache::getDefaultDriver()];
        try {
            config(['database.connections.checkout_select_concurrency' => [
                'driver' => 'sqlite', 'database' => $files, 'prefix' => '', 'foreign_key_constraints' => true, 'busy_timeout' => 10000,
            ]]);
            DB::setDefaultConnection('checkout_select_concurrency');
            Cache::setDefaultDriver('database');
            Artisan::call('migrate:fresh', ['--database' => 'checkout_select_concurrency', '--force' => true]);

            $this->withoutVite();
            $buyer = $this->customer();
            $tabs = [];
            foreach ([['Shop Gỗ', 'ban', '125000', 'GO10K', '115000.00'], ['Shop Vải', 'ao', '80000', 'VAI10K', '70000.00']] as [$name, $slug, $price, $code, $total]) {
                $shop = $this->openShop(['shop_name' => $name]);
                $this->coupon($shop, $code);
                $variant = $this->sellable($shop, $slug, $price);
                $item = collect($this->addToCart($buyer, $variant)->assertCreated()->json('data.shops'))
                    ->flatMap(fn (array $group) => $group['items'])->firstWhere('variantId', $variant)['id'];
                $tabs[] = ['items' => [$item], 'coupons' => [$shop->id => $code], 'shop' => $name, 'total' => $total];
            }

            foreach ($tabs as $index => $tab) {
                $input = ['user' => $buyer->id, 'items' => $tab['items'], 'coupons' => $tab['coupons'], 'database' => $files,
                    'ready' => $ready[$index], 'start' => $start, 'barrier' => $barrier[$index], 'other_barrier' => $barrier[1 - $index]];
                $process = new Process([PHP_BINARY, base_path('tests/Support/checkout-select-worker.php'), json_encode($input, JSON_THROW_ON_ERROR)], base_path(), [
                    'APP_ENV' => 'testing', 'APP_KEY' => 'base64:'.base64_encode(str_repeat('c', 32)), 'DB_URL' => '',
                    'DB_CONNECTION' => 'sqlite', 'DB_DATABASE' => $files,
                    'CACHE_STORE' => 'database', 'SESSION_DRIVER' => 'array', 'QUEUE_CONNECTION' => 'sync', 'MAIL_MAILER' => 'array',
                ], timeout: 25);
                $process->start();
                $processes[] = $process;
            }
            $deadline = microtime(true) + 15;
            while ((! is_file($ready[0]) || ! is_file($ready[1])) && microtime(true) < $deadline) {
                usleep(10000);
            }
            foreach ($processes as $index => $process) {
                $this->assertFileExists($ready[$index], $process->getErrorOutput().$process->getOutput());
            }
            file_put_contents($start, 'start');

            $urls = [];
            foreach ($processes as $process) {
                $process->wait();
                $this->assertTrue($process->isSuccessful(), $process->getErrorOutput().$process->getOutput());
                $result = json_decode($process->getOutput(), true, flags: JSON_THROW_ON_ERROR);
                $this->assertSame(302, $result['status']);
                $this->assertMatchesRegularExpression('#/checkout\?selection=[A-Za-z0-9]{20}\z#', (string) $result['location']);
                $urls[] = $result['location'];
            }

            $this->assertCount(2, (array) Cache::get(CheckoutPageController::SELECTIONS.$buyer->id));
            foreach ($tabs as $index => $tab) {
                $this->actingAs($buyer)->get($urls[$index])->assertOk()->assertInertia(fn (Assert $page) => $page
                    ->where('error', null)
                    ->has('preview.shops', 1)
                    ->where('preview.shops.0.shop.name', $tab['shop'])
                    ->where('preview.shops.0.items.0.id', $tab['items'][0])
                    ->where('preview.shops.0.voucher.code', array_values($tab['coupons'])[0])
                    ->where('preview.total', $tab['total']));
            }
        } finally {
            foreach ($processes as $process) {
                if ($process->isRunning()) {
                    $process->stop();
                }
            }
            Cache::forgetDriver('database');
            Cache::setDefaultDriver($previous[1]);
            DB::setDefaultConnection($previous[0]);
            DB::purge('checkout_select_concurrency');
            foreach ([$start, ...$ready, ...$barrier, $files, $files.'-wal', $files.'-shm', $files.'-journal'] as $file) {
                if (is_file($file)) {
                    unlink($file);
                }
            }
        }
    }
}
