<?php

namespace Tests\Feature\Orders;

use App\Services\Orders\OrderQueries;
use App\Services\Points\KalaPoints;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Tests\Feature\Cart\Concerns\BuildsCart;
use Tests\TestCase;

class LegacyCommerceUpgradeTest extends TestCase
{
    use BuildsCart;

    public function test_legacy_database_upgrades_without_losing_orders_xu_quota_or_sellable_stock(): void
    {
        $database = tempnam(sys_get_temp_dir(), 'commerce-upgrade-');
        $previous = DB::getDefaultConnection();
        config(['database.connections.upgrade_test' => ['driver' => 'sqlite', 'database' => $database, 'prefix' => '', 'foreign_key_constraints' => true]]);
        DB::setDefaultConnection('upgrade_test');
        try {
            $mainOnly = ['2026_12_18_100000_create_order_tables.php', '2026_12_18_200000_create_order_cancellation_audits_table.php',
                '2026_12_19_000000_add_variant_options_to_orderdetails.php', '2026_12_19_010000_add_original_price_to_orderdetails.php',
                '2026_12_19_020000_create_notification_sequences.php', '2026_12_20_000000_create_product_review_tables.php',
                '2026_12_29_010000_unify_commerce_order_storage.php', '2026_12_29_020000_normalize_legacy_order_codes.php',
                '2026_12_30_000000_add_order_codes_to_suborders.php'];
            foreach (glob(database_path('migrations/*.php')) as $path) {
                $name = basename($path);
                if (in_array($name, $mainOnly, true)) {
                    continue;
                }
                $fixture = base_path('tests/Fixtures/legacy-commerce/'.$name);
                Artisan::call('migrate', ['--database' => 'upgrade_test', '--path' => [is_file($fixture) ? $fixture : $path], '--realpath' => true, '--force' => true]);
            }
            $buyer = $this->customer();
            $points = app(KalaPoints::class);
            $points->record($buyer->id, 50, 'TEST_CREDIT', 'opening', 'Opening');
            $orders = [];
            $suborders = [];
            $lines = [];
            $variants = [];
            $products = [];
            foreach (['SHIPPING', 'COMPLETED'] as $index => $status) {
                $shop = $this->openShop();
                $variants[] = $variant = $this->sellable($shop, 'legacy-'.$index);
                $products[] = $product = DB::table('product_variants')->where('id', $variant)->value('product_id');
                DB::table('inventories')->where('variant_id', $variant)->update(['quantity' => 9, 'sold_quantity' => 1, 'reserved_quantity' => 0]);
                $orders[] = $order = $this->insertRow('orders', ['user_id' => $buyer->id, 'idempotency_key' => 'legacy-'.$index,
                    'quote_id' => (string) Str::uuid(), 'payment_method' => 'COD', 'total' => 99000,
                    'address' => json_encode(['recipient_name' => 'Khách', 'recipient_phone' => '0901234567', 'province_city' => 'Hà Nội', 'ward' => 'Phường', 'address_detail' => '123 Đường Test']),
                    'created_at' => now(), 'updated_at' => now()]);
                $suborders[] = $sub = $this->insertRow('suborders', ['order_id' => $order, 'shop_id' => $shop->id, 'status' => $status,
                    'subtotal' => 100000, 'coupon_discount' => 0, 'total' => 99000, 'points_used' => 10, 'points_discount' => 1000,
                    'points_policy' => json_encode(config('kala')), 'created_at' => now(), 'updated_at' => now()]);
                $lines[] = $line = $this->insertRow('order_lines', ['suborder_id' => $sub, 'variant_id' => $variant,
                    'product_id' => $product, 'product_name' => 'Tên lúc mua '.$index, 'sku' => 'OLD-'.$index,
                    'quantity' => 1, 'unit_price' => 100000, 'original_price' => 120000, 'line_total' => 100000]);
                DB::table('order_status_history')->insert(['suborder_id' => $sub, 'actor_id' => $buyer->id, 'from_status' => null, 'to_status' => $status, 'created_at' => now()]);
                $points->record($buyer->id, -10, 'REDEEM', $sub, 'Legacy spend');
            }
            $points->record($buyer->id, 9, 'ORDER_REWARD', $suborders[1], 'Legacy reward');
            $review = $this->insertRow('customer_reviews', ['suborder_id' => $suborders[1], 'product_id' => $products[1], 'user_id' => $buyer->id,
                'rating' => 5, 'body' => 'Đánh giá chờ duyệt', 'status' => 'PENDING', 'created_at' => now(), 'updated_at' => now()]);
            $shopId = DB::table('products')->where('id', $products[0])->value('shop_id');
            $campaign = $this->insertRow('flash_campaigns', ['shop_id' => $shopId, 'name' => 'Legacy', 'start_at' => now()->subHour(), 'end_at' => now()->addHour(),
                'state' => 'LIVE', 'approval_status' => 'APPROVED', 'revision' => 1, 'created_at' => now(), 'updated_at' => now()]);
            $offer = $this->insertRow('flash_offers', ['campaign_id' => $campaign, 'variant_id' => $variants[0], 'sale_price' => 80000, 'quota' => 5, 'per_customer_limit' => 2, 'allocated_quantity' => 1]);
            $reservation = $this->insertRow('flash_reservations', ['order_line_id' => $lines[0], 'offer_id' => $offer, 'user_id' => $buyer->id, 'quantity' => 1, 'created_at' => now()]);
            $ledger = json_encode(DB::table('kala_transactions')->orderBy('sequence')->get());
            Artisan::call('migrate', ['--database' => 'upgrade_test', '--force' => true]);
            $this->assertDatabaseCount('orders', 2);
            $this->assertDatabaseCount('orderdetails', 2);
            $shopCodes = DB::table('suborders')->pluck('order_code')->all();
            $this->assertCount(2, array_unique($shopCodes));
            foreach ($shopCodes as $code) {
                $this->assertMatchesRegularExpression('/\ADH\d{6}-[A-Z0-9]{6}\z/', $code);
            }
            $this->assertSame($ledger, json_encode(DB::table('kala_transactions')->orderBy('sequence')->get()));
            $this->assertSame(39, $points->balance($buyer->id));
            $this->assertDatabaseHas('orderdetails', ['id' => $lines[0], 'product_name' => 'Tên lúc mua 0', 'sku' => 'OLD-0']);
            $this->assertDatabaseHas('productreviews', ['id' => $review, 'content' => 'Đánh giá chờ duyệt', 'status' => 'PENDING']);
            $this->assertDatabaseHas('flash_reservations', ['id' => $reservation, 'order_line_id' => $lines[0]]);
            $this->assertDatabaseHas('flash_offers', ['id' => $offer, 'allocated_quantity' => 1]);
            $this->assertDatabaseHas('inventories', ['variant_id' => $variants[0], 'quantity' => 10, 'reserved_quantity' => 1, 'sold_quantity' => 0]);
            $this->assertDatabaseHas('inventories', ['variant_id' => $variants[1], 'quantity' => 9, 'reserved_quantity' => 0, 'sold_quantity' => 1]);
            $this->assertSame([], DB::select('PRAGMA foreign_key_check'));
            $this->assertFalse(Schema::hasTable('order_lines'));
            $detail = app(OrderQueries::class)->find($buyer, $suborders[1]);
            $this->assertSame('COMPLETED', $detail->status);
            $this->assertSame('123 Đường Test', $detail->address['address_detail']);
        } finally {
            DB::disconnect('upgrade_test');
            DB::setDefaultConnection($previous);
            DB::purge('upgrade_test');
            foreach ([$database, $database.'-wal', $database.'-shm', $database.'-journal'] as $file) {
                if (is_file($file)) {
                    unlink($file);
                }
            }
        }
    }
}
