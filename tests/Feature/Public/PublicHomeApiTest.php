<?php

namespace Tests\Feature\Public;

use App\Models\Shop;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Feature\Public\Concerns\BuildsPublicCatalog;
use Tests\TestCase;

/**
 * GET /api/public/home: API gộp cho trang chủ (SCRUM-73).
 */
class PublicHomeApiTest extends TestCase
{
    use BuildsPublicCatalog;
    use RefreshDatabase;

    private const BLOCKS = ['categories', 'brands', 'banners', 'shops', 'featuredProducts', 'newProducts'];

    // Nhóm A: luồng thành công

    public function test_home_returns_every_block_with_active_content(): void
    {
        $shop = $this->openShop(['slug' => 'shop-mo']);
        $root = $this->category('thoi-trang');
        $this->category('ao', $root);
        $this->brand('sen');
        $this->banner('Khuyến mãi', image: '/km.png');
        $this->product($shop, 'thuong', ['category_id' => $root]);
        $this->product($shop, 'noi-bat', ['is_featured' => true]);

        $response = $this->api('home')->assertOk()
            ->assertJsonPath('success', true)->assertJsonPath('message', 'Lấy dữ liệu trang chủ thành công.')
            ->assertJsonStructure(['data' => [
                'categories' => ['*' => ['id', 'name', 'slug', 'imageUrl', 'children']],
                'brands' => ['*' => ['id', 'name', 'slug', 'logoUrl']],
                'banners' => ['*' => ['id', 'title', 'imageUrl', 'priority']],
                'shops' => ['*' => ['id', 'name', 'slug', 'logoUrl', 'bannerUrl', 'addressProvince', 'ratingAverage', 'ratingCount', 'followersCount']],
                'featuredProducts' => ['*' => ['id', 'name', 'slug', 'price', 'shop', 'category', 'brand', 'tags']],
                'newProducts' => ['*' => ['id', 'name', 'slug', 'price', 'shop', 'category', 'brand', 'tags']],
            ]]);
        $this->assertSame(self::BLOCKS, array_keys($response->json('data')));
        $response->assertJsonPath('data.categories.0.slug', 'thoi-trang')
            ->assertJsonPath('data.categories.0.children.0.slug', 'ao')
            ->assertJsonPath('data.banners.0.title', 'Khuyến mãi')
            ->assertJsonPath('data.shops.0.slug', 'shop-mo');
        $this->assertSame(['noi-bat'], $this->slugs($response, 'data.featuredProducts'));
        $this->assertSame(['noi-bat', 'thuong'], $this->slugs($response, 'data.newProducts'));
    }

    public function test_home_blocks_match_the_dedicated_endpoints(): void
    {
        $this->category('thoi-trang');
        $this->brand('sen');
        $this->banner('Một');

        $home = $this->api('home')->assertOk();
        $home->assertJsonPath('data.categories', $this->api('categories')->json('data'))
            ->assertJsonPath('data.brands', $this->api('brands')->json('data'))
            ->assertJsonPath('data.banners', $this->api('banners')->json('data'));
    }

    // Nhóm B: quy tắc hiển thị

    public function test_home_hides_every_kind_of_unpublished_content(): void
    {
        $open = $this->openShop(['slug' => 'shop-mo']);
        $pending = Shop::factory()->create(['slug' => 'shop-cho']);
        $this->category('danh-muc-an', status: 'INACTIVE');
        $this->brand('brand-an', 'INACTIVE');
        $this->banner('Banner ẩn', status: 'INACTIVE');
        $this->product($open, 'nhap', ['status' => 'PENDING', 'is_featured' => true]);
        $this->product($pending, 'cua-shop-cho', ['is_featured' => true]);
        $this->product($open, 'bien-the-an', ['is_featured' => true], [['price' => 100, 'status' => 'INACTIVE']]);

        $this->api('home')->assertOk()
            ->assertJsonPath('data.categories', [])
            ->assertJsonPath('data.brands', [])
            ->assertJsonPath('data.banners', [])
            ->assertJsonPath('data.featuredProducts', [])
            ->assertJsonPath('data.newProducts', [])
            ->assertJsonPath('data.shops.0.slug', 'shop-mo')
            ->assertJsonCount(1, 'data.shops');
    }

    // Nhóm F: trường hợp biên

    public function test_empty_database_returns_every_block_as_an_empty_array(): void
    {
        $this->api('home')->assertOk()->assertExactJson([
            'success' => true,
            'message' => 'Lấy dữ liệu trang chủ thành công.',
            'data' => array_fill_keys(self::BLOCKS, []),
        ]);
    }

    public function test_home_limits_shops_and_product_blocks_to_eight_items(): void
    {
        foreach (range(1, 10) as $i) {
            $shop = $this->openShop(['followers_count' => $i]);
            $this->product($shop, "sp-$i", ['is_featured' => true]);
        }

        $response = $this->api('home')->assertOk()
            ->assertJsonCount(8, 'data.shops')
            ->assertJsonCount(8, 'data.featuredProducts')
            ->assertJsonCount(8, 'data.newProducts');
        // Shop nhiều người theo dõi nhất đứng đầu; sản phẩm mới nhất đứng đầu.
        $this->assertSame(10, $response->json('data.shops.0.followersCount'));
        $this->assertSame('sp-10', $response->json('data.newProducts.0.slug'));
    }

    public function test_home_query_count_does_not_grow_with_content(): void
    {
        $seed = function (int $from, int $to) {
            foreach (range($from, $to) as $i) {
                $shop = $this->openShop();
                $this->category("dm-$i");
                $this->brand("br-$i");
                $this->banner("bn-$i");
                $this->product($shop, "sp-$i", ['is_featured' => true]);
            }
        };

        $seed(1, 2);
        $few = $this->countQueries('home');
        $seed(3, 12);

        $this->assertSame($few, $this->countQueries('home'));
    }
}
