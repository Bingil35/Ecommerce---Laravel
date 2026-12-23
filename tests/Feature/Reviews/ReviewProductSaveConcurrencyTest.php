<?php

namespace Tests\Feature\Reviews;

use App\Services\Catalog\ProductManagement;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Symfony\Component\Process\Process;
use Tests\Feature\Reviews\Concerns\BuildsReviews;
use Tests\TestCase;

/**
 * Khách gửi đánh giá đúng lúc chủ shop lưu cùng sản phẩm (hai tiến trình, hai kết nối): cả hai phải thành công
 * ngay lần đầu, không bên nào deadlock.
 *
 * Deadlock do khóa dòng chỉ xảy ra trên MySQL/MariaDB, nên test chỉ chạy khi đặt TEST_MYSQL_DATABASE trỏ tới một
 * database dành riêng cho test: database này bị migrate:fresh. Có thể đặt thêm TEST_MYSQL_HOST, TEST_MYSQL_PORT,
 * TEST_MYSQL_USERNAME, TEST_MYSQL_PASSWORD. Thứ tự khóa được kiểm tra ở mọi máy trong CustomerReviewApiTest.
 */
class ReviewProductSaveConcurrencyTest extends TestCase
{
    use BuildsReviews;

    public function test_a_review_and_a_product_save_do_not_deadlock(): void
    {
        $database = (string) getenv('TEST_MYSQL_DATABASE');
        if ($database === '') {
            $this->markTestSkipped('Đặt TEST_MYSQL_DATABASE (database riêng cho test) để chạy trên MySQL/MariaDB.');
        }
        $env = [
            'DB_CONNECTION' => 'mysql', 'DB_DATABASE' => $database,
            'DB_HOST' => getenv('TEST_MYSQL_HOST') ?: '127.0.0.1', 'DB_PORT' => getenv('TEST_MYSQL_PORT') ?: '3306',
            'DB_USERNAME' => getenv('TEST_MYSQL_USERNAME') ?: 'root', 'DB_PASSWORD' => getenv('TEST_MYSQL_PASSWORD') ?: '',
        ];
        $files = tempnam(sys_get_temp_dir(), 'review-save-');
        $start = $files.'.start';
        $ready = [$files.'.ready-0', $files.'.ready-1'];
        $barrier = [$files.'.barrier-0', $files.'.barrier-1'];
        $processes = [];
        $previous = DB::getDefaultConnection();
        try {
            config(['database.connections.review_save_concurrency' => [
                ...config('database.connections.mysql'), 'url' => null, 'database' => $database, 'host' => $env['DB_HOST'],
                'port' => $env['DB_PORT'], 'username' => $env['DB_USERNAME'], 'password' => $env['DB_PASSWORD'],
            ]]);
            DB::setDefaultConnection('review_save_concurrency');
            Artisan::call('migrate:fresh', ['--database' => 'review_save_concurrency', '--force' => true]);

            $owner = $this->seller();
            $shop = $this->shopOf($owner);
            $buyer = $this->buyer();
            // Sản phẩm một phân loại "Trắng", tạo bằng chính chức năng của chủ shop rồi mở bán.
            $white = ['sku' => 'LY-TRANG', 'values' => ['Trắng'], 'price' => '120000', 'status' => 'ACTIVE'];
            $data = ['name' => 'Ly gốm', 'slug' => 'ly-gom', 'status' => 'DRAFT', 'media' => []];
            $product = app(ProductManagement::class)->save($shop, $owner, null, [
                ...$data, 'options' => [['name' => 'Màu', 'values' => ['Trắng']]], 'variants' => [[...$white, 'stock' => 10]],
            ]);
            DB::table('products')->where('id', $product)->update(['status' => 'ACTIVE']);
            $variant = (string) DB::table('product_variants')->where('product_id', $product)->value('id');
            $suborder = $this->deliveredPurchase($buyer, $variant);
            // Lần lưu chạy cùng lúc với đánh giá: đổi tên, thêm phân loại "Đen". Luồng này khóa shop, sản phẩm, biến thể
            // rồi ghi lịch sử kho cho biến thể mới.
            $data = [
                ...$data, 'name' => 'Ly gốm men', 'revision' => (int) DB::table('products')->where('id', $product)->value('revision'),
                'options' => [['name' => 'Màu', 'values' => ['Trắng', 'Đen']]],
                'variants' => [
                    [...$white, 'id' => $variant],
                    ['sku' => 'LY-DEN', 'values' => ['Đen'], 'price' => '130000', 'stock' => 5, 'status' => 'ACTIVE'],
                ],
            ];

            foreach ([
                ['action' => 'review', 'user' => $buyer->id, 'suborder' => $suborder, 'variant' => $variant],
                ['action' => 'save', 'user' => $owner->id, 'shop' => $shop->id, 'product' => $product, 'data' => $data],
            ] as $index => $input) {
                $input += ['database' => $database, 'ready' => $ready[$index], 'start' => $start,
                    'barrier' => $barrier[$index], 'other_barrier' => $barrier[1 - $index]];
                $process = new Process([PHP_BINARY, base_path('tests/Support/review-product-save-worker.php'), json_encode($input, JSON_THROW_ON_ERROR)], base_path(), [
                    'APP_ENV' => 'testing', 'APP_KEY' => 'base64:'.base64_encode(str_repeat('d', 32)), 'DB_URL' => '', ...$env,
                    'CACHE_STORE' => 'array', 'SESSION_DRIVER' => 'array', 'QUEUE_CONNECTION' => 'sync', 'MAIL_MAILER' => 'array',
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

            foreach ($processes as $process) {
                $process->wait();
                $this->assertTrue($process->isSuccessful(), $process->getErrorOutput().$process->getOutput());
                $this->assertSame(['ok' => true, 'attempts' => 1], json_decode($process->getOutput(), true, flags: JSON_THROW_ON_ERROR));
            }
            $row = DB::table('products')->where('id', $product)->first(['name', 'rating_average', 'rating_count']);
            $this->assertSame(['Ly gốm men', 4.0, 1], [$row?->name, (float) $row?->rating_average, (int) $row?->rating_count]);
            $this->assertSame(1, (int) DB::table('shops')->where('id', $shop->id)->value('rating_count'));
        } finally {
            foreach ($processes as $process) {
                if ($process->isRunning()) {
                    $process->stop();
                }
            }
            DB::setDefaultConnection($previous);
            DB::purge('review_save_concurrency');
            foreach ([$start, ...$ready, ...$barrier, $files] as $file) {
                if (is_file($file)) {
                    unlink($file);
                }
            }
        }
    }
}
