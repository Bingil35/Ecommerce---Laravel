<?php

namespace Tests\Feature\Shops;

use App\Models\Shop;
use App\Models\User;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use RuntimeException;
use Tests\TestCase;

/**
 * Migration xây lại bảng shops phải giữ dữ liệu cũ và không bao giờ âm thầm làm mất dữ liệu.
 */
class RebuildShopsTableMigrationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        // Test gọi riêng down() của migration này trong khi products và các bảng sau vẫn trỏ khóa ngoại vào shops; MySQL không
        // cho xóa bảng đang được tham chiếu. Rollback theo đúng thứ tự trên MySQL được kiểm tra ở MigrationRollbackTest.
        if (DB::getDriverName() !== 'sqlite') {
            $this->markTestSkipped('Chỉ chạy trên SQLite.');
        }
    }

    private function migration(): Migration
    {
        return require database_path('migrations/2026_11_29_100000_rebuild_shops_table.php');
    }

    /**
     * Đưa bảng shops về dạng tối giản của migration phân quyền (lúc này bảng đang trống nên được phép).
     */
    private function rollBackToLegacyTable(): Migration
    {
        $migration = $this->migration();
        $migration->down();

        $this->assertTrue(Schema::hasColumn('shops', 'name'));
        $this->assertFalse(Schema::hasColumn('shops', 'shop_name'));

        return $migration;
    }

    public function test_existing_shops_are_copied_into_the_new_table()
    {
        $migration = $this->rollBackToLegacyTable();
        $first = User::factory()->create();
        $second = User::factory()->create();
        $third = User::factory()->create();
        DB::table('shops')->insert([
            ['owner_user_id' => $first->id, 'name' => 'Cửa hàng Đồ Gỗ', 'created_at' => '2026-11-29 10:00:00', 'updated_at' => '2026-11-30 11:00:00'],
            ['owner_user_id' => $second->id, 'name' => 'Cửa hàng Đồ Gỗ', 'created_at' => '2026-11-29 12:00:00', 'updated_at' => '2026-11-29 12:00:00'],
            ['owner_user_id' => $third->id, 'name' => str_repeat('a', 255), 'created_at' => null, 'updated_at' => null],
        ]);

        $migration->up();

        $this->assertSame(3, DB::table('shops')->count());
        $this->assertFalse(Schema::hasTable('shops_rebuilt'));

        $shops = Shop::query()->orderBy('created_at')->get()->keyBy('owner_user_id');
        $this->assertSame('Cửa hàng Đồ Gỗ', $shops[$first->id]->shop_name);
        $this->assertSame('cua-hang-do-go', $shops[$first->id]->slug);
        $this->assertSame('cua-hang-do-go-2', $shops[$second->id]->slug);
        $this->assertSame(str_repeat('a', 255), $shops[$third->id]->slug);
        $this->assertSame('2026-11-29 10:00:00', $shops[$first->id]->created_at?->format('Y-m-d H:i:s'));
        $this->assertSame('2026-11-30 11:00:00', $shops[$first->id]->updated_at?->format('Y-m-d H:i:s'));

        foreach ($shops as $shop) {
            $this->assertTrue(Str::isUuid($shop->id));
            $this->assertSame('PENDING', $shop->status->value);
            $this->assertSame(0, $shop->rating_count);
        }
    }

    public function test_the_new_table_keeps_its_keys_and_constraints_after_copying()
    {
        $migration = $this->rollBackToLegacyTable();
        $owner = User::factory()->create();
        DB::table('shops')->insert(['owner_user_id' => $owner->id, 'name' => 'Shop A']);

        $migration->up();

        $this->assertCount(1, Schema::getForeignKeys('shops'));
        $indexes = collect(Schema::getIndexes('shops'))->pluck('name');
        $this->assertContains('shops_owner_user_id_unique', $indexes);
        $this->assertContains('shops_slug_unique', $indexes);
        $this->assertContains('shops_status_index', $indexes);

        // Vẫn chặn cửa hàng thứ hai của cùng chủ ở mức database.
        $this->expectException(UniqueConstraintViolationException::class);
        Shop::create(['owner_user_id' => $owner->id, 'shop_name' => 'Shop B']);
    }

    public function test_duplicate_owners_stop_the_migration_and_leave_the_old_table_untouched()
    {
        $migration = $this->rollBackToLegacyTable();
        $owner = User::factory()->create();
        DB::table('shops')->insert([
            ['owner_user_id' => $owner->id, 'name' => 'Shop 1'],
            ['owner_user_id' => $owner->id, 'name' => 'Shop 2'],
        ]);

        try {
            $migration->up();
            $this->fail('Expected the migration to stop on duplicate owners.');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString((string) $owner->id, $e->getMessage());
        }

        $this->assertTrue(Schema::hasColumn('shops', 'name'));
        $this->assertSame(['Shop 1', 'Shop 2'], DB::table('shops')->orderBy('id')->pluck('name')->all());
        $this->assertFalse(Schema::hasTable('shops_rebuilt'));
    }

    public function test_rollback_refuses_to_drop_shops_that_have_data()
    {
        $shop = Shop::factory()->create(['phone' => '0912345678']);

        try {
            $this->migration()->down();
            $this->fail('Expected the rollback to refuse while shops has data.');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('1 cửa hàng', $e->getMessage());
        }

        $this->assertTrue(Schema::hasColumn('shops', 'shop_name'));
        $this->assertSame('0912345678', $shop->fresh()?->phone);
    }

    public function test_an_empty_table_can_be_rolled_back_and_migrated_again()
    {
        $migration = $this->rollBackToLegacyTable();

        $migration->up();

        $this->assertTrue(Schema::hasColumn('shops', 'shop_name'));
        $this->assertSame(0, DB::table('shops')->count());
    }

    /**
     * Bảng có cấu trúc giống bảng shops tối giản cũ, dùng để dựng lại các tình huống dừng giữa chừng.
     *
     * @param  list<int>  $ownerIds
     */
    private function createLegacyShapedTable(string $name, array $ownerIds): void
    {
        Schema::create($name, function ($table) {
            $table->id();
            $table->foreignId('owner_user_id');
            $table->string('name');
            $table->timestamps();
        });

        foreach ($ownerIds as $ownerId) {
            DB::table($name)->insert(['owner_user_id' => $ownerId, 'name' => "Shop {$ownerId}"]);
        }
    }

    public function test_the_old_table_is_only_removed_after_the_swap_succeeds()
    {
        $migration = $this->rollBackToLegacyTable();
        $owner = User::factory()->create();
        DB::table('shops')->insert(['owner_user_id' => $owner->id, 'name' => 'Shop A']);

        $migration->up();

        $this->assertTrue(Schema::hasColumn('shops', 'shop_name'));
        $this->assertFalse(Schema::hasTable('shops_legacy'));
        $this->assertFalse(Schema::hasTable('shops_rebuilt'));
        $this->assertSame([$owner->id], DB::table('shops')->pluck('owner_user_id')->map(fn ($id) => (int) $id)->all());
    }

    public function test_a_leftover_replacement_table_from_a_failed_run_is_built_again()
    {
        $migration = $this->rollBackToLegacyTable();
        $owner = User::factory()->create();
        DB::table('shops')->insert(['owner_user_id' => $owner->id, 'name' => 'Shop A']);
        Schema::create('shops_rebuilt', function ($table) {
            $table->id();
            $table->string('half_done');
        });

        $migration->up();

        $this->assertFalse(Schema::hasTable('shops_rebuilt'));
        $this->assertSame('Shop A', Shop::query()->sole()->shop_name);
    }

    public function test_a_run_that_stopped_after_the_swap_is_finished_on_the_next_run()
    {
        $migration = $this->rollBackToLegacyTable();
        $owner = User::factory()->create();
        DB::table('shops')->insert(['owner_user_id' => $owner->id, 'name' => 'Shop A']);
        $migration->up();

        // Giả lập lần chạy trước dừng ngay sau khi hoán đổi: bảng cũ vẫn còn dưới tên shops_legacy.
        $this->createLegacyShapedTable('shops_legacy', [$owner->id]);

        $migration->up();

        $this->assertFalse(Schema::hasTable('shops_legacy'));
        $this->assertSame('Shop A', Shop::query()->sole()->shop_name);
    }

    public function test_a_mismatch_after_the_swap_gives_the_old_table_back()
    {
        $migration = $this->rollBackToLegacyTable();
        $owner = User::factory()->create();
        $missing = User::factory()->create();
        DB::table('shops')->insert(['owner_user_id' => $owner->id, 'name' => 'Shop A']);
        $migration->up();

        // Bảng cũ có một cửa hàng mà bảng mới không có: phải trả bảng cũ lại cho ứng dụng.
        $this->createLegacyShapedTable('shops_legacy', [$owner->id, $missing->id]);

        try {
            $migration->up();
            $this->fail('Expected the migration to stop when the tables do not match.');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('Đã trả lại bảng shops cũ', $e->getMessage());
        }

        $this->assertTrue(Schema::hasColumn('shops', 'name'));
        $this->assertSame(2, DB::table('shops')->count());
        $this->assertTrue(Schema::hasColumn('shops_rebuilt', 'shop_name'));
        $this->assertFalse(Schema::hasTable('shops_legacy'));
    }

    public function test_an_unexpected_shops_legacy_table_stops_before_any_change()
    {
        $migration = $this->rollBackToLegacyTable();
        $owner = User::factory()->create();
        DB::table('shops')->insert(['owner_user_id' => $owner->id, 'name' => 'Shop A']);
        $this->createLegacyShapedTable('shops_legacy', [$owner->id]);

        try {
            $migration->up();
            $this->fail('Expected the migration to stop when shops_legacy already exists.');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('shops_legacy', $e->getMessage());
        }

        $this->assertTrue(Schema::hasColumn('shops', 'name'));
        $this->assertSame(['Shop A'], DB::table('shops')->pluck('name')->all());
        $this->assertFalse(Schema::hasTable('shops_rebuilt'));
    }

    public function test_a_shop_registered_after_an_interrupted_swap_is_kept()
    {
        $migration = $this->rollBackToLegacyTable();
        $owner = User::factory()->create();
        DB::table('shops')->insert(['owner_user_id' => $owner->id, 'name' => 'Shop A']);
        $migration->up();

        // Lần chạy trước dừng ngay sau khi hoán đổi, rồi có người đăng ký cửa hàng vào bảng mới.
        $this->createLegacyShapedTable('shops_legacy', [$owner->id]);
        Shop::factory()->create(['shop_name' => 'Shop B']);

        $migration->up();

        $this->assertFalse(Schema::hasTable('shops_legacy'));
        $this->assertSame(['Shop A', 'Shop B'], Shop::query()->orderBy('shop_name')->pluck('shop_name')->all());
    }

    /**
     * Dừng migration ngay trước câu lệnh SQL đầu tiên khớp mẫu, như khi mất kết nối giữa chừng.
     */
    private function interruptBefore(string $pattern): void
    {
        $interrupted = false;

        DB::connection()->beforeExecuting(function (string $query) use ($pattern, &$interrupted): void {
            if (! $interrupted && preg_match($pattern, $query) === 1) {
                $interrupted = true;

                throw new RuntimeException('Giả lập gián đoạn.');
            }
        });
    }

    private function assertRollbackIsInterrupted(Migration $migration): void
    {
        try {
            $migration->down();
            $this->fail('Expected the rollback to be interrupted.');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('Giả lập gián đoạn.', $e->getMessage());
        }
    }

    private function assertRolledBackCleanly(): void
    {
        $this->assertSame(['id', 'owner_user_id', 'name', 'created_at', 'updated_at'], Schema::getColumnListing('shops'));
        $this->assertCount(1, Schema::getForeignKeys('shops'));
        $this->assertFalse(Schema::hasTable('shops_rollback'));
        $this->assertFalse(Schema::hasTable('shops_discarded'));
    }

    public function test_rollback_interrupted_while_building_the_old_table_keeps_shops_and_can_run_again()
    {
        $migration = $this->migration();
        $this->interruptBefore('/^create table "shops_rollback"/i');

        $this->assertRollbackIsInterrupted($migration);
        $this->assertTrue(Schema::hasColumn('shops', 'shop_name'));

        $migration->down();

        $this->assertRolledBackCleanly();
    }

    public function test_rollback_interrupted_during_the_swap_keeps_shops_and_can_run_again()
    {
        $migration = $this->migration();
        // Dừng giữa hai lần đổi tên: cả hai phải được hoàn tác cùng nhau.
        $this->interruptBefore('/^alter table "shops_rollback" rename to "shops"/i');

        $this->assertRollbackIsInterrupted($migration);
        $this->assertTrue(Schema::hasColumn('shops', 'shop_name'));
        $this->assertFalse(Schema::hasTable('shops_discarded'));

        $migration->down();

        $this->assertRolledBackCleanly();
    }

    public function test_rollback_interrupted_after_the_swap_is_finished_on_the_next_run()
    {
        $migration = $this->migration();
        $this->interruptBefore('/^drop table "shops_discarded"/i');

        $this->assertRollbackIsInterrupted($migration);
        $this->assertTrue(Schema::hasColumn('shops', 'name'));
        $this->assertTrue(Schema::hasTable('shops_discarded'));

        $migration->down();

        $this->assertRolledBackCleanly();
    }

    public function test_a_shop_registered_just_before_the_rollback_swap_is_given_back()
    {
        $migration = $this->migration();
        $owner = User::factory()->create();
        $registered = false;

        // Cửa hàng được đăng ký sau khi rollback đã đếm bảng trống nhưng trước khi hoán đổi tên.
        DB::connection()->beforeExecuting(function (string $query) use ($owner, &$registered): void {
            if (! $registered && str_starts_with($query, 'create table "shops_rollback"')) {
                $registered = true;
                Shop::factory()->for($owner, 'owner')->create(['shop_name' => 'Shop mới']);
            }
        });

        try {
            $migration->down();
            $this->fail('Expected the rollback to refuse once a shop was registered.');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('1 cửa hàng', $e->getMessage());
        }

        $this->assertTrue($registered);
        $this->assertSame('Shop mới', Shop::query()->sole()->shop_name);
        $this->assertFalse(Schema::hasTable('shops_discarded'));
    }
}
