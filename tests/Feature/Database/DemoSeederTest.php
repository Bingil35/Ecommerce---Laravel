<?php

namespace Tests\Feature\Database;

use App\Enums\OrderStatus;
use App\Models\User;
use Database\Seeders\DemoSeeder;
use Database\Seeders\StorefrontDemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Mockery;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Tests\TestCase;

/**
 * Dữ liệu demo (SCRUM-47) phải đủ cho kịch bản demo, nhất quán với tồn kho/voucher và chạy lại không trùng.
 */
class DemoSeederTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        Storage::fake('local');
        Storage::fake('public');
    }

    public function test_demo_data_covers_every_role_and_order_state(): void
    {
        $this->seed(DemoSeeder::class);

        $roles = fn (string $email) => User::query()->firstWhere('email', $email)?->roles()->orderBy('name')->pluck('name')->all();
        $this->assertSame(['ADMIN'], $roles(DemoSeeder::ADMIN_EMAIL));
        $this->assertSame(['CUSTOMER'], $roles(DemoSeeder::CUSTOMER_EMAIL));
        $this->assertSame(['CUSTOMER', 'SHOP_OWNER'], $roles(DemoSeeder::CLOTH_OWNER_EMAIL));
        $this->assertSame(['SHOP_OWNER'], $roles(StorefrontDemoSeeder::OWNER_EMAIL));
        foreach (DemoSeeder::REVIEWERS as [$email]) {
            $this->assertSame(['CUSTOMER'], $roles($email));
        }

        $this->assertSame(['ACTIVE' => 2, 'PENDING' => 1], DB::table('shops')->pluck('status')->countBy()->sortKeys()->all());
        $this->assertSame(['Thành phố Hà Nội'], DB::table('shops')->distinct()->pluck('address_province')->all());
        $this->assertSame(['Áo khoác gió hai lớp'], DB::table('products')->where('status', 'PENDING')->pluck('name')->all());
        // Khách chính: đã giao (2 shop), đã hủy, đang giao, đã xác nhận, chờ xác nhận (2 shop); 4 khách đánh giá: mỗi người 2 phần đã giao.
        $statuses = DB::table('suborders')->pluck('status')->countBy()->sortKeys()->all();
        $this->assertSame(['CANCELLED' => 1, 'CONFIRMED' => 1, 'DELIVERED' => 10, 'PENDING' => 2, 'SHIPPING' => 1], $statuses);
        $this->assertEqualsCanonicalizing(array_column(OrderStatus::cases(), 'value'), array_keys($statuses));
        $this->assertSame(2, DB::table('cartdetails')->count());
        $this->assertSame(1, DB::table('ordercancellationaudits')->count());
        // Ảnh theo màu thật sự có file để trang sản phẩm hiển thị.
        foreach (DB::table('product_media')->pluck('path') as $path) {
            Storage::disk('local')->assertExists($path);
        }
    }

    public function test_shipped_orders_went_through_the_shop_order_flow(): void
    {
        $this->seed(DemoSeeder::class);

        // Mỗi phần đang giao hoặc đã giao (và phần dừng ở "Đã xác nhận") đều do chính chủ shop chuyển từng bước, như trên trang "Đơn hàng của shop".
        $steps = DB::table('orderstatushistories as h')->join('suborders as s', 's.id', '=', 'h.suborder_id')
            ->join('shops as sh', 'sh.id', '=', 's.shop_id')->whereIn('h.new_status', ['CONFIRMED', 'SHIPPING'])
            ->get(['h.new_status', 'h.changed_by', 'sh.owner_user_id']);
        $this->assertSame(['CONFIRMED' => 12, 'SHIPPING' => 11], $steps->countBy('new_status')->sortKeys()->all());
        $this->assertTrue($steps->every(fn (object $step) => (int) $step->changed_by === (int) $step->owner_user_id));
        // Khách nhận thông báo cho mỗi bước của shop.
        $this->assertSame(23, DB::table('notifications')->where('reference_type', 'ORDER')
            ->whereNotIn('user_id', DB::table('shops')->select('owner_user_id'))->count());
    }

    public function test_ratings_come_from_real_reviews(): void
    {
        $this->seed(DemoSeeder::class);

        $this->assertSame(16, DB::table('productreviews')->count());
        $this->assertSame(7, DB::table('productreviewlikes')->count());
        $this->assertSame(2, DB::table('reviewreplies')->count());

        // Số sao lưu ở sản phẩm và shop khớp bảng đánh giá; sản phẩm đang bán nào cũng có đánh giá thật.
        foreach (['products' => 'r.product_id', 'shops' => 'p.shop_id'] as $table => $key) {
            $rows = DB::table("$table as t")
                ->leftJoinSub(DB::table('productreviews as r')->join('products as p', 'p.id', '=', 'r.product_id')
                    ->groupBy($key)->select("$key as owner_id")->selectRaw('COUNT(*) as total, AVG(r.rating) as average'),
                    'agg', 'agg.owner_id', '=', 't.id')
                ->get(['t.status', 't.rating_average', 't.rating_count', 'agg.total', 'agg.average']);
            foreach ($rows as $row) {
                $this->assertSame((int) $row->total, (int) $row->rating_count, $table);
                $this->assertEqualsWithDelta((float) $row->average, (float) $row->rating_average, 0.01, $table);
                if ($row->status === 'ACTIVE') {
                    $this->assertGreaterThan(0, (int) $row->total, $table);
                }
            }
        }

        // Kịch bản demo: "Hữu ích nhất" đưa đánh giá 3 lượt thích lên đầu, "Mới nhất" thì không.
        $reviews = fn (string $sort) => $this->getJson("/api/public/products/samsung-galaxy-a56-5g/reviews?sort=$sort")
            ->assertOk()->json('data');
        $this->assertSame(['average' => '4.50', 'count' => 2], array_intersect_key($reviews('newest')['summary'], ['average' => 1, 'count' => 1]));
        $this->assertSame(['H***o', 'L***h'], array_column($reviews('newest')['items'], 'author'));
        $this->assertSame([3, 0], array_column($reviews('helpful')['items'], 'likes'));

        // Khách chính đã đánh giá áo, còn điện thoại để đánh giá trong buổi demo.
        $customer = User::query()->firstWhere('email', DemoSeeder::CUSTOMER_EMAIL);
        $this->assertSame(['AO-THUN-COTTON-KALA-TRANG-M'], DB::table('productreviews as r')
            ->join('product_variants as v', 'v.id', '=', 'r.variant_id')->where('r.user_id', $customer?->id)->pluck('v.sku')->all());
    }

    public function test_stock_and_vouchers_match_the_seeded_orders(): void
    {
        $this->seed(DemoSeeder::class);

        // Hàng đang giữ = số lượng trong các đơn con chưa xong; đã bán = các đơn con đã giao.
        $quantities = fn (array $statuses) => DB::table('orderdetails as d')->join('suborders as s', 's.id', '=', 'd.suborder_id')
            ->whereIn('s.status', $statuses)->sum('d.quantity');
        $this->assertSame((int) $quantities(['PENDING', 'CONFIRMED', 'SHIPPING']), (int) DB::table('inventories')->sum('reserved_quantity'));
        $this->assertSame((int) $quantities(['DELIVERED']), (int) DB::table('inventories')->sum('sold_quantity'));
        // Voucher của đơn đã hủy được hoàn lượt; voucher của đơn đang giao vẫn tính.
        $this->assertSame(['DON500K' => 0, 'GIAM10' => 0, 'HETHAN' => 0, 'VAI20K' => 1],
            DB::table('coupons')->orderBy('code')->pluck('used_count', 'code')->map(fn ($count) => (int) $count)->all());
        $this->assertSame(1, (int) DB::table('inventories')->where('low_stock_threshold', 5)->count());
    }

    public function test_running_it_again_does_not_duplicate_anything(): void
    {
        $this->seed(DemoSeeder::class);
        $before = $this->rowCounts();

        $this->seed(DemoSeeder::class);

        $this->assertSame($before, $this->rowCounts());
    }

    /** Lỗi ở từng bước sau khi đơn đầu tiên đã tạo: giao hàng, đánh giá, lượt hữu ích, phản hồi, và đơn của khách chính. */
    #[DataProvider('failingSteps')]
    public function test_a_failure_after_orders_are_created_leaves_nothing_behind_and_a_rerun_completes(string $table, int $occurrence): void
    {
        $seen = 0;
        DB::listen(function ($query) use (&$seen, $table, $occurrence): void {
            // SQLite: insert or ignore into "bảng"; MySQL: insert ignore into `bảng`.
            if (preg_match('/^insert ((or )?ignore )?into ["`]'.$table.'["`]/', $query->sql) === 1 && ++$seen === $occurrence) {
                throw new RuntimeException("Mất kết nối khi ghi $table");
            }
        });

        try {
            $this->seed(DemoSeeder::class);
            $this->fail('Seeder phải báo lỗi.');
        } catch (RuntimeException $e) {
            $this->assertSame("Mất kết nối khi ghi $table", $e->getMessage());
        }
        // Không còn đơn dở dang, hàng đang giữ hay lượt voucher nào.
        foreach (['orders', 'suborders', 'cartdetails', 'productreviews', 'productreviewlikes', 'reviewreplies', 'notifications'] as $empty) {
            $this->assertSame(0, DB::table($empty)->count(), $empty);
        }
        $this->assertSame(0, (int) DB::table('inventories')->sum('reserved_quantity'));
        $this->assertSame(0, (int) DB::table('coupons')->sum('used_count'));

        // Chạy lại: đủ như lần seed không lỗi, và chạy thêm lần nữa không trùng.
        $this->seed(DemoSeeder::class);
        $complete = $this->rowCounts();
        $this->assertSame(
            ['orders' => 9, 'suborders' => 15, 'cartdetails' => 2, 'productreviews' => 16, 'productreviewlikes' => 7, 'reviewreplies' => 2],
            array_intersect_key($complete, array_flip(['orders', 'suborders', 'cartdetails', 'productreviews', 'productreviewlikes', 'reviewreplies'])),
        );
        $this->seed(DemoSeeder::class);
        $this->assertSame($complete, $this->rowCounts());
    }

    public static function failingSteps(): array
    {
        return [
            // Mỗi đơn 2 shop ghi 2 dòng lịch sử lúc đặt; dòng thứ 3 là lúc shop xác nhận đơn đầu tiên.
            'giao hàng' => ['orderstatushistories', 3],
            'đánh giá' => ['productreviews', 2],
            'lượt hữu ích' => ['productreviewlikes', 1],
            'phản hồi' => ['reviewreplies', 2],
            // 4 đơn đầu là của khách đánh giá, đơn thứ 6 là đơn thứ hai của khách chính.
            'đơn của khách chính' => ['orders', 6],
        ];
    }

    public function test_a_failed_image_write_stops_the_seeder_and_a_rerun_creates_the_images(): void
    {
        $disk = Mockery::mock(Storage::disk('local'));
        $disk->shouldReceive('put')->andReturn(true, false);
        Storage::set('local', $disk);

        try {
            $this->seed(DemoSeeder::class);
            $this->fail('Seeder phải báo lỗi.');
        } catch (RuntimeException $e) {
            $this->assertStringStartsWith('Không ghi được ảnh demo products/', $e->getMessage());
        }
        // Sản phẩm bị hoàn tác cùng bản ghi ảnh, nên lần chạy sau tạo lại đủ.
        $this->assertSame(0, DB::table('product_media')->count());
        $this->assertFalse(DB::table('products')->where('slug', 'ao-thun-cotton-kala')->exists());

        Storage::fake('local');
        $this->seed(DemoSeeder::class);
        $paths = DB::table('product_media')->pluck('path');
        $this->assertCount(3, $paths);
        foreach ($paths as $path) {
            Storage::disk('local')->assertExists($path);
        }
    }

    /** @return array<string, int> */
    private function rowCounts(): array
    {
        $tables = ['users', 'shops', 'products', 'product_variants', 'product_media', 'coupons', 'orders', 'suborders', 'cartdetails',
            'inventory_movements', 'orderstatushistories', 'productreviews', 'productreviewlikes', 'reviewreplies', 'notifications'];

        return array_combine($tables, array_map(fn (string $table) => DB::table($table)->count(), $tables));
    }

    public function test_demo_accounts_can_sign_in_with_the_documented_password(): void
    {
        $this->seed(DemoSeeder::class);

        $this->post('/login', ['email' => DemoSeeder::CUSTOMER_EMAIL, 'password' => 'password'])->assertRedirect();
        $this->assertAuthenticatedAs(User::query()->firstWhere('email', DemoSeeder::CUSTOMER_EMAIL));
        $this->get('/account/orders')->assertOk();
    }
}
