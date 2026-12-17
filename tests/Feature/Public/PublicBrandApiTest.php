<?php

namespace Tests\Feature\Public;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Feature\Public\Concerns\BuildsPublicCatalog;
use Tests\TestCase;

/**
 * GET /api/public/brands: thương hiệu công khai (SCRUM-73).
 */
class PublicBrandApiTest extends TestCase
{
    use BuildsPublicCatalog;
    use RefreshDatabase;

    public function test_active_brands_are_listed_in_sort_order_with_public_fields_only(): void
    {
        $this->brand('sen', sort: 2);
        $lotus = $this->brand('lotus', sort: 1);

        $this->api('brands')->assertOk()
            ->assertJsonPath('success', true)->assertJsonPath('message', 'Lấy thương hiệu thành công.')
            ->assertJsonStructure(['data' => ['*' => ['id', 'name', 'slug', 'logoUrl']]])
            ->assertJsonPath('data.0', ['id' => $lotus, 'name' => 'Lotus', 'slug' => 'lotus', 'logoUrl' => '/logo/lotus.png'])
            ->assertJsonPath('data.1.slug', 'sen')
            ->assertJsonMissingPath('data.0.status')->assertJsonMissingPath('data.0.sort_order');
    }

    public function test_inactive_brand_is_not_listed_publicly(): void
    {
        $this->brand('sen');
        $this->brand('an', 'INACTIVE');

        $this->assertSame(['sen'], $this->slugs($this->api('brands'), 'data'));
    }

    public function test_brand_without_any_public_product_is_still_listed(): void
    {
        // Hành vi hiện tại: danh sách thương hiệu không lọc theo sản phẩm công khai.
        $this->brand('chua-co-hang');
        $pending = $this->openShop();
        $pending->update(['status' => 'PENDING']);
        $this->product($pending, 'sp-cho-duyet', ['brand_id' => $this->brand('co-hang-an')]);

        $this->assertSame(['chua-co-hang', 'co-hang-an'], $this->slugs($this->api('brands'), 'data'));
        $this->api('products?brand=chua-co-hang')->assertOk()->assertJsonPath('data.items', [])
            ->assertJsonPath('data.pagination.total', 0);
    }

    public function test_empty_database_returns_an_empty_brand_list(): void
    {
        $this->api('brands')->assertOk()->assertJsonPath('data', []);
    }
}
