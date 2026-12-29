<?php

namespace Tests\Feature\Orders;

use App\Services\Orders\OrderCode;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Feature\Cart\Concerns\BuildsCart;
use Tests\TestCase;

class OrderCodeTest extends TestCase
{
    use BuildsCart, RefreshDatabase;

    public function test_code_generation_retries_an_existing_code(): void
    {
        $this->insertRow('orders', ['user_id' => $this->customer()->id, 'order_code' => 'DH261218-ABC123']);
        Str::createRandomStringsUsingSequence(['ABC123', 'DEF456']);
        try {
            $this->assertSame('DH261218-DEF456', OrderCode::generate('2026-12-18 10:00:00'));
        } finally {
            Str::createRandomStringsNormally();
        }
    }

    public function test_normalization_changes_only_generated_legacy_codes_and_keeps_order_references(): void
    {
        $buyer = $this->customer();
        $order = (string) Str::uuid();
        DB::table('orders')->insert(['id' => $order, 'user_id' => $buyer->id,
            'order_code' => 'DH-'.strtoupper(str_replace('-', '', $order)), 'created_at' => '2026-12-18 10:00:00']);
        $address = $this->insertRow('orderaddresses', ['recipient_name' => 'Khách', 'recipient_phone' => '0901234567',
            'recipient_city' => 'Hà Nội', 'ward' => 'Phường Test', 'address_detail' => '123 Đường Test', 'is_default' => false]);
        $sub = $this->insertRow('suborders', ['order_id' => $order, 'shop_id' => $this->openShop()->id, 'order_address_id' => $address]);
        $existing = $this->insertRow('orders', ['user_id' => $buyer->id, 'order_code' => 'DH261219-ABC123']);
        $custom = $this->insertRow('orders', ['user_id' => $buyer->id, 'order_code' => 'DH-CUSTOM-REFERENCE']);
        $migration = require database_path('migrations/2026_12_29_020000_normalize_legacy_order_codes.php');
        $migration->up();
        $code = DB::table('orders')->where('id', $order)->value('order_code');
        $this->assertMatchesRegularExpression('/\ADH261218-[A-Z0-9]{6}\z/', $code);
        $this->assertDatabaseHas('suborders', ['id' => $sub, 'order_id' => $order]);
        $this->assertDatabaseHas('orders', ['id' => $existing, 'order_code' => 'DH261219-ABC123']);
        $this->assertDatabaseHas('orders', ['id' => $custom, 'order_code' => 'DH-CUSTOM-REFERENCE']);
        $migration->up();
        $this->assertDatabaseHas('orders', ['id' => $order, 'order_code' => $code]);
    }

    public function test_generator_retries_a_code_already_used_by_a_shop_order(): void
    {
        $parent = $this->insertRow('orders', ['user_id' => $this->customer()->id, 'order_code' => 'DH261218-PARENT']);
        $address = $this->insertRow('orderaddresses', ['recipient_name' => 'Khách', 'is_default' => false]);
        $this->insertRow('suborders', ['order_id' => $parent, 'shop_id' => $this->openShop()->id,
            'order_address_id' => $address, 'order_code' => 'DH261218-ABC123']);
        Str::createRandomStringsUsingSequence(['ABC123', 'DEF456']);
        try {
            $this->assertSame('DH261218-DEF456', OrderCode::generate('2026-12-18 10:00:00'));
        } finally {
            Str::createRandomStringsNormally();
        }
    }

    public function test_shop_code_backfill_preserves_existing_codes_and_is_idempotent(): void
    {
        $parent = $this->insertRow('orders', ['user_id' => $this->customer()->id, 'order_code' => 'DH261218-PARENT']);
        $address = $this->insertRow('orderaddresses', ['recipient_name' => 'Khách', 'is_default' => false]);
        $values = ['order_id' => $parent, 'shop_id' => $this->openShop()->id, 'order_address_id' => $address,
            'created_at' => '2026-12-18 10:00:00'];
        $first = $this->insertRow('suborders', [...$values, 'order_code' => 'DH261218-ABC123']);
        $second = $this->insertRow('suborders', $values);
        $migration = require database_path('migrations/2026_12_30_000000_add_order_codes_to_suborders.php');
        $migration->up();
        $codes = DB::table('suborders')->orderBy('id')->pluck('order_code', 'id')->all();
        $this->assertSame('DH261218-ABC123', $codes[$first]);
        $this->assertMatchesRegularExpression('/\ADH261218-[A-Z0-9]{6}\z/', $codes[$second]);
        $this->assertNotSame($codes[$first], $codes[$second]);
        $migration->up();
        $this->assertSame($codes, DB::table('suborders')->orderBy('id')->pluck('order_code', 'id')->all());
    }
}
