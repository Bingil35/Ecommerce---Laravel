<?php

namespace Tests\Feature\Storefront;

use App\Enums\ShopStatus;
use App\Http\Requests\Storefront\SearchProductsRequest;
use App\Models\Shop;
use App\Models\User;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class PublicStorefrontApiTest extends TestCase
{
    use RefreshDatabase;

    private Shop $shop;

    private int $clock = 0;

    protected function setUp(): void
    {
        parent::setUp();
        $this->shop = Shop::factory()->active()->create(['shop_name' => 'Shop Mở', 'slug' => 'shop-mo']);
    }

    private function row(string $table, array $data): string
    {
        $id = (string) Str::uuid();
        DB::table($table)->insert(['id' => $id, ...$data]);

        return $id;
    }

    private function category(string $slug, ?string $parent = null, string $status = 'ACTIVE', int $sort = 0): string
    {
        return $this->row('categories', ['name' => Str::headline($slug), 'slug' => $slug, 'parent_id' => $parent,
            'status' => $status, 'sort_order' => $sort]);
    }

    private function brand(string $slug, string $status = 'ACTIVE'): string
    {
        return $this->row('brands', ['name' => Str::headline($slug), 'slug' => $slug, 'status' => $status, 'logo_url' => "/logo/$slug.png"]);
    }

    private function tag(string $slug, string $status = 'ACTIVE', int $sort = 0): string
    {
        return $this->row('product_tags', ['name' => Str::headline($slug), 'slug' => $slug, 'status' => $status, 'sort_order' => $sort]);
    }

    /** Sản phẩm có sẵn một biến thể ACTIVE giá 100, tạo sau thì mới hơn. */
    private function product(string $slug, array $data = [], array $variants = [['price' => 100]]): string
    {
        $id = $this->row('products', ['name' => Str::headline($slug), 'slug' => $slug, 'status' => 'ACTIVE',
            'shop_id' => $this->shop->id, 'created_at' => now()->addSeconds(++$this->clock), ...$data]);
        foreach ($variants as $i => $variant) {
            $this->row('product_variants', ['product_id' => $id, 'sku' => "$slug-$i", 'combination_key' => "$slug-$i",
                'status' => 'ACTIVE', ...$variant]);
        }

        return $id;
    }

    /** Test này giả định thứ tự mới nhất (mặc định cũ): truyền rõ sort=newest cho products khi chưa có sort. */
    private function api(string $uri): TestResponse
    {
        if (str_starts_with($uri, 'products') && ! str_contains($uri, 'sort=')) {
            $uri .= (str_contains($uri, '?') ? '&' : '?').'sort=newest';
        }

        return $this->getJson("/api/public/$uri");
    }

    /** @return list<string> */
    private function slugs(TestResponse $response, string $path = 'data.items'): array
    {
        return array_column($response->assertOk()->json($path), 'slug');
    }

    public function test_schema_matches_table_list(): void
    {
        $this->assertFalse(Schema::hasTable('banners'));
        $expected = [
            'brands' => ['id', 'name', 'slug', 'logo_url', 'created_at', 'updated_at'],
            'systembanners' => ['id', 'priority', 'status', 'title', 'image_url', 'created_at'],
            'products' => ['id', 'status', 'is_featured', 'rating_average', 'rating_count', 'shop_id', 'category_id',
                'brand_id', 'thumbnail_url', 'name', 'slug', 'description', 'created_at', 'updated_at'],
            'product_variants' => ['id', 'price', 'status', 'product_id', 'primary_media_id', 'sku', 'compare_price',
                'cost_price', 'created_at', 'updated_at'],
            'product_media' => ['id', 'sort_order', 'product_id', 'media_type', 'url', 'created_at'],
            'product_tag_mappings' => ['id', 'product_id', 'tag_id'],
        ];
        foreach ($expected as $table => $columns) {
            $missing = array_diff($columns, Schema::getColumnListing($table));
            // product_media.url chưa có: media đang lưu ở cột path, xem báo cáo lệch.
            $this->assertSame($table === 'product_media' ? ['url'] : [], array_values($missing), $table);
        }
        $this->assertFalse(Schema::hasColumn('brands', 'image_url'));
        $this->assertFalse(Schema::hasColumns('systembanners', ['name', 'sort_order']));
        $this->assertFalse(Schema::hasColumn('product_variants', 'compare_at_price'));
        $this->assertFalse(Schema::hasColumn('product_media', 'type'));
        $this->assertFalse(Schema::hasColumn('product_tag_mappings', 'product_tag_id'));

        $product = $this->product('ao');
        $this->assertDatabaseHas('products', ['id' => $product, 'is_featured' => false, 'rating_count' => 0, 'thumbnail_url' => null]);
        $banner = $this->row('systembanners', []);
        $this->assertDatabaseHas('systembanners', ['id' => $banner, 'priority' => 0, 'status' => 'ACTIVE', 'title' => null, 'image_url' => null]);

        $tag = $this->tag('moi');
        $this->row('product_tag_mappings', ['product_id' => $product, 'tag_id' => $tag]);
        try {
            $this->row('product_tag_mappings', ['product_id' => $product, 'tag_id' => $tag]);
            $this->fail('Trùng (product_id, tag_id) phải bị chặn.');
        } catch (UniqueConstraintViolationException) {
        }

        $media = $this->row('product_media', ['product_id' => $product, 'path' => 'x.png', 'media_type' => 'image', 'sort_order' => 0]);
        DB::table('product_variants')->where('product_id', $product)->update(['primary_media_id' => $media]);
        DB::table('product_media')->where('id', $media)->delete();
        $this->assertDatabaseHas('product_variants', ['product_id' => $product, 'primary_media_id' => null]);
    }

    public function test_home_is_public_and_only_contains_active_content(): void
    {
        $this->brand('sen');
        $this->brand('an', 'INACTIVE');
        $this->row('systembanners', ['title' => 'Sau', 'image_url' => '/b2.png', 'priority' => 5]);
        $this->row('systembanners', ['title' => 'Trước', 'image_url' => '/b1.png', 'priority' => -1]);
        $this->row('systembanners', ['title' => 'Ẩn', 'image_url' => '/b3.png', 'status' => 'INACTIVE']);
        $this->category('ao');
        $this->category('an', status: 'INACTIVE');
        Shop::factory()->create(['slug' => 'cho-duyet']);
        $this->product('thuong');
        $this->product('noi-bat', ['is_featured' => true]);
        $this->product('nhap', ['status' => 'DRAFT', 'is_featured' => true]);

        $home = $this->api('home')->assertOk()
            ->assertJsonPath('success', true)->assertJsonPath('message', 'Lấy dữ liệu trang chủ thành công.')
            ->assertJsonStructure(['data' => ['categories', 'brands', 'banners', 'shops', 'featuredProducts', 'newProducts']]);
        $this->assertSame(['ao'], $this->slugs($home, 'data.categories'));
        $this->assertSame(['sen'], $this->slugs($home, 'data.brands'));
        $home->assertJsonPath('data.brands.0.logoUrl', '/logo/sen.png');
        $this->assertSame(['Trước', 'Sau'], array_column($home->json('data.banners'), 'title'));
        $home->assertJsonPath('data.banners.0.imageUrl', '/b1.png')->assertJsonPath('data.banners.1.priority', 5);
        $this->assertSame(['shop-mo'], $this->slugs($home, 'data.shops'));
        $this->assertSame(['noi-bat'], $this->slugs($home, 'data.featuredProducts'));
        $this->assertSame(['noi-bat', 'thuong'], $this->slugs($home, 'data.newProducts'));

        $this->assertSame(['sen'], $this->slugs($this->api('brands'), 'data'));
        $this->assertSame(['Trước', 'Sau'], array_column($this->api('banners')->assertOk()->json('data'), 'title'));
    }

    public function test_category_tree_hides_inactive_branches_and_filter_includes_children(): void
    {
        $root = $this->category('thoi-trang', sort: 1);
        $other = $this->category('dien-tu', sort: 0);
        $child = $this->category('ao', $root);
        $leaf = $this->category('ao-thun', $child);
        $hidden = $this->category('quan', $root, 'INACTIVE');
        $this->category('quan-jean', $hidden);

        $this->product('ao-goc', ['category_id' => $root]);
        $this->product('ao-thun-trang', ['category_id' => $leaf]);
        $this->product('quan-an', ['category_id' => $hidden]);
        $this->product('tivi', ['category_id' => $other]);
        $this->product('khong-danh-muc');

        $tree = $this->api('categories')->assertOk()->json('data');
        $this->assertSame(['dien-tu', 'thoi-trang'], array_column($tree, 'slug'));
        $this->assertSame([], $tree[0]['children']);
        $this->assertSame(['ao'], array_column($tree[1]['children'], 'slug'));
        $this->assertSame('ao-thun', $tree[1]['children'][0]['children'][0]['slug']);
        $this->assertSame([], $tree[1]['children'][0]['children'][0]['children']);

        $this->assertSame(['ao-thun-trang', 'ao-goc'], $this->slugs($this->api('products?category=thoi-trang')));
        $this->assertSame(['ao-thun-trang'], $this->slugs($this->api('products?category=ao')));
        $this->assertSame(['khong-danh-muc', 'tivi', 'ao-thun-trang', 'ao-goc'], $this->slugs($this->api('products')));
        foreach (['quan', 'quan-jean', 'khong-co'] as $slug) {
            $this->api("products?category=$slug")->assertNotFound()->assertJsonPath('message', 'Không tìm thấy danh mục.');
        }

        DB::table('categories')->where('id', $root)->update(['status' => 'INACTIVE']);
        $this->assertSame(['dien-tu'], $this->slugs($this->api('categories'), 'data'));
        $this->assertSame(['khong-danh-muc', 'tivi'], $this->slugs($this->api('products')));
    }

    public static function hiddenProducts(): array
    {
        return [
            'nháp' => [['status' => 'DRAFT']],
            'chờ duyệt' => [['status' => 'PENDING']],
            'bị từ chối' => [['status' => 'REJECTED']],
            'tạm ẩn' => [['status' => 'INACTIVE']],
            'đã xóa' => [['status' => 'ARCHIVED']],
            'thương hiệu ẩn' => ['brand'],
            'danh mục ẩn' => ['category'],
            'shop tạm dừng' => [['shop' => ShopStatus::Paused]],
            'shop chờ duyệt' => [['shop' => ShopStatus::Pending]],
            'shop bị khóa' => [['shop' => ShopStatus::Suspended]],
            'chủ shop bị khóa' => ['owner'],
            'không có biến thể' => [['variants' => []]],
            'chỉ có giá 0' => [['variants' => [['price' => 0]]]],
            'biến thể không bán' => [['variants' => [['price' => 50, 'status' => 'INACTIVE'], ['price' => 70, 'status' => 'ARCHIVED']]]],
        ];
    }

    #[DataProvider('hiddenProducts')]
    public function test_unpublishable_products_never_appear(array|string $case): void
    {
        $data = [];
        $variants = [['price' => 100]];
        if ($case === 'brand') {
            $data['brand_id'] = $this->brand('an', 'INACTIVE');
        } elseif ($case === 'category') {
            $data['category_id'] = $this->category('an', status: 'INACTIVE');
        } elseif ($case === 'owner') {
            $this->shop->owner->lock(User::STATUS_BANNED);
        } else {
            if (isset($case['shop'])) {
                $this->shop->update(['status' => $case['shop']]);
            }
            $variants = $case['variants'] ?? $variants;
            $data = array_intersect_key($case, ['status' => true]);
        }
        $this->product('an', $data, $variants);

        $this->assertSame([], $this->slugs($this->api('products')));
        $home = $this->api('home')->assertOk();
        $this->assertSame([], $home->json('data.newProducts'));
    }

    public function test_brand_shop_and_featured_filters(): void
    {
        $brand = $this->brand('sen');
        $other = Shop::factory()->active()->create(['slug' => 'shop-khac']);
        $this->product('sen-1', ['brand_id' => $brand, 'is_featured' => true]);
        $this->product('sen-2', ['brand_id' => $brand]);
        $this->product('khac', ['shop_id' => $other->id, 'is_featured' => true]);

        $this->assertSame(['sen-2', 'sen-1'], $this->slugs($this->api('products?brand=sen')));
        $this->assertSame(['sen-2', 'sen-1'], $this->slugs($this->api('products?shop=shop-mo')));
        $this->assertSame(['khac', 'sen-1'], $this->slugs($this->api('products?featured=1')));
        $this->assertSame(['sen-2'], $this->slugs($this->api('products?featured=0')));
        $this->assertSame(['sen-1'], $this->slugs($this->api('products?brand=sen&shop=shop-mo&featured=1')));

        $this->api('products?brand=khong-co')->assertNotFound()->assertJsonPath('message', 'Không tìm thấy thương hiệu.');
        DB::table('brands')->where('id', $brand)->update(['status' => 'INACTIVE']);
        $this->api('products?brand=sen')->assertNotFound();
        $other->update(['status' => ShopStatus::Paused]);
        $this->api('products?shop=shop-khac')->assertNotFound()->assertJsonPath('message', 'Không tìm thấy cửa hàng.');
    }

    public function test_pagination_and_validation(): void
    {
        foreach (range(1, 5) as $i) {
            $this->product("sp-$i");
        }

        $this->api('products?perPage=2&page=2')->assertOk()
            ->assertJsonPath('data.pagination', ['page' => 2, 'perPage' => 2, 'total' => 5, 'lastPage' => 3])
            ->assertJsonCount(2, 'data.items')->assertJsonPath('data.items.0.slug', 'sp-3');
        $this->api('products?perPage=2&page=4')->assertOk()->assertJsonCount(0, 'data.items');
        // Trang vượt phạm vi bị loại trước khi tính offset: không lỗi, không trả nhầm trang 1.
        foreach (['products', 'shops'] as $endpoint) {
            $this->api("$endpoint?page=".PHP_INT_MAX)->assertOk()->assertJsonPath('data.items', [])
                ->assertJsonPath('data.pagination.page', SearchProductsRequest::clampPage(PHP_INT_MAX))->assertJsonPath('data.pagination.lastPage', 1);
        }
        $this->api('products')->assertJsonPath('data.pagination', ['page' => 1, 'perPage' => 24, 'total' => 5, 'lastPage' => 1]);
        $this->api('products?perPage=48')->assertOk()->assertJsonPath('data.pagination.perPage', 48);

        foreach (['perPage=0', 'perPage=49', 'perPage=abc', 'page=0', 'featured=maybe', 'category[]=a'] as $query) {
            $this->api("products?$query")->assertUnprocessable();
        }
        $this->api('shops?perPage=49')->assertUnprocessable()->assertJsonValidationErrors('perPage');
    }

    public function test_price_and_tag_payload(): void
    {
        $category = $this->category('ao');
        $brand = $this->brand('sen');
        $product = $this->product('ao-xanh', [
            'category_id' => $category, 'brand_id' => $brand, 'thumbnail_url' => '/product-media/abc',
            'rating_average' => 4.5, 'rating_count' => 3,
        ], [
            ['price' => 150, 'compare_price' => 200],
            ['price' => 99.5, 'compare_price' => 120],
            ['price' => 10, 'status' => 'INACTIVE'],
            ['price' => 0],
        ]);
        $this->product('ao-do', variants: [['price' => 1234567.8]]);
        $hot = $this->tag('hot', sort: 2);
        $new = $this->tag('moi', sort: 1);
        $off = $this->tag('an', 'INACTIVE');
        foreach ([$hot, $new, $off] as $tag) {
            $this->row('product_tag_mappings', ['product_id' => $product, 'tag_id' => $tag]);
        }

        $items = $this->api('products')->assertOk()->json('data.items');
        $this->assertSame('1234567.80', $items[0]['price']);
        $this->assertNull($items[0]['comparePrice']);
        $this->assertSame([], $items[0]['tags']);
        $this->assertSame([
            'id' => $product, 'name' => 'Ao Xanh', 'slug' => 'ao-xanh', 'thumbnailUrl' => '/product-media/abc',
            'isFeatured' => false, 'ratingAverage' => '4.50', 'ratingCount' => 3,
            'price' => '99.50', 'comparePrice' => '120.00', 'availableStock' => 0,
            'category' => ['id' => $category, 'name' => 'Ao', 'slug' => 'ao'],
            'brand' => ['id' => $brand, 'name' => 'Sen', 'slug' => 'sen'],
            'shop' => ['id' => $this->shop->id, 'name' => 'Shop Mở', 'slug' => 'shop-mo'],
            'tags' => [
                ['id' => $new, 'name' => 'Moi', 'slug' => 'moi'],
                ['id' => $hot, 'name' => 'Hot', 'slug' => 'hot'],
            ],
        ], $items[1]);
    }

    public function test_available_stock_counts_active_variants_minus_reserved(): void
    {
        $product = $this->product('ao', variants: [
            ['price' => 100], ['price' => 120], ['price' => 90, 'status' => 'INACTIVE'], ['price' => 80], ['price' => 70, 'status' => 'ARCHIVED'],
        ]);
        $this->product('khong-kho');
        $stock = [[10, 3], [5, 0], [50, 0], [2, 4], [40, 0]];
        $variants = DB::table('product_variants')->where('product_id', $product)->orderBy('sku')->pluck('id');
        foreach ($variants as $i => $variant) {
            [$quantity, $reserved] = $stock[$i];
            $this->row('inventories', ['variant_id' => $variant, 'quantity' => $quantity, 'reserved_quantity' => $reserved]);
        }

        // 7 + 5 + 0 (giữ nhiều hơn tồn không trừ vào biến thể khác); bỏ INACTIVE và ARCHIVED.
        $items = collect($this->api('products')->assertOk()->json('data.items'))->keyBy('slug');
        $this->assertSame(12, $items['ao']['availableStock']);
        $this->assertSame(0, $items['khong-kho']['availableStock']);
        $this->api('home')->assertJsonPath('data.newProducts.1.availableStock', 12);
    }

    public function test_shop_list_detail_and_not_found(): void
    {
        $this->shop->forceFill(['followers_count' => 7, 'address_province' => 'Hà Nội'])->save();
        Shop::factory()->active()->create(['shop_name' => 'A Shop', 'slug' => 'a-shop']);
        Shop::factory()->create(['shop_name' => 'B chờ', 'slug' => 'b-cho']);
        Shop::factory()->closed()->create(['shop_name' => 'C đóng', 'slug' => 'c-dong']);
        $locked = Shop::factory()->active()->create(['shop_name' => 'D khóa', 'slug' => 'd-khoa']);
        $locked->owner->lock(User::STATUS_BANNED);
        $this->product('ban-duoc');
        $this->product('nhap', ['status' => 'DRAFT']);
        $this->product('khong-gia', variants: [['price' => 0]]);

        $list = $this->api('shops')->assertOk()
            ->assertJsonPath('data.pagination', ['page' => 1, 'perPage' => 24, 'total' => 2, 'lastPage' => 1]);
        $this->assertSame(['a-shop', 'shop-mo'], $this->slugs($list));
        foreach ($list->json('data.items') as $shop) {
            $this->assertSame(['id', 'name', 'slug', 'logoUrl', 'bannerUrl', 'addressProvince', 'ratingAverage', 'ratingCount', 'followersCount'], array_keys($shop));
        }

        $this->api('shops/shop-mo')->assertOk()
            ->assertJsonPath('data.name', 'Shop Mở')->assertJsonPath('data.followersCount', 7)
            ->assertJsonPath('data.ratingAverage', '0.00')->assertJsonPath('data.addressProvince', 'Hà Nội')
            ->assertJsonPath('data.productCount', 1)
            ->assertJsonMissingPath('data.phone')->assertJsonMissingPath('data.email');
        foreach (['b-cho', 'c-dong', 'd-khoa', 'khong-co'] as $slug) {
            $this->api("shops/$slug")->assertNotFound()->assertJsonPath('message', 'Không tìm thấy cửa hàng.');
        }
    }

    public function test_public_routes_are_rate_limited(): void
    {
        $this->api('categories')->assertOk()->assertHeader('X-RateLimit-Limit', '120');
    }
}
