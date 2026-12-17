<?php

namespace Tests\Feature\Shops;

use App\Http\Resources\ShopResource;
use App\Models\Shop;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Tests\TestCase;

class ShopResourceTest extends TestCase
{
    use RefreshDatabase;

    public function test_it_matches_the_shop_response_shape_used_by_the_frontend()
    {
        $shop = Shop::factory()->create([
            'shop_name' => 'Shop A',
            'slug' => 'shop-a',
            'logo_url' => '/storage/shops/1/logo.png',
        ]);

        $json = (new ShopResource($shop))->toArray(new Request);

        $this->assertSame([
            'id', 'shopName', 'slug', 'logoUrl', 'bannerUrl', 'phone', 'email', 'address',
            'addressProvince', 'addressWard', 'addressDetail', 'status', 'reviewNote', 'createdAt',
        ], array_keys($json));
        $this->assertSame((string) $shop->id, $json['id']);
        $this->assertSame('Shop A', $json['shopName']);
        $this->assertSame('shop-a', $json['slug']);
        $this->assertSame('/storage/shops/1/logo.png', $json['logoUrl']);
        $this->assertSame('PENDING', $json['status']);
        $this->assertNull($json['reviewNote']);
        $this->assertSame($shop->created_at?->toIso8601String(), $json['createdAt']);
    }

    public function test_shops_use_uuid_keys_as_in_the_table_spec()
    {
        $shop = Shop::factory()->create();

        $this->assertTrue(Str::isUuid($shop->id));
        $this->assertTrue(Str::isUuid((new ShopResource($shop))->toArray(new Request)['id']));
        $this->assertSame('0.00', $shop->fresh()?->rating_average);
    }

    public function test_a_rejected_shop_reports_the_rejected_status()
    {
        $shop = Shop::factory()->rejected()->create();

        $this->assertSame('REJECTED', (new ShopResource($shop))->toArray(new Request)['status']);
        $this->assertDatabaseHas('shops', ['id' => $shop->id, 'status' => 'REJECTED']);
    }
}
