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
}
