<?php

namespace Tests\Feature\Public;

use App\Enums\ProductSort;
use App\Enums\ShopStatus;
use App\Http\Requests\Storefront\SearchProductsRequest;
use App\Models\Shop;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Feature\Public\Concerns\BuildsPublicCatalog;
use Tests\TestCase;

/**
 * GET /api/public/products (SCRUM-77): kết hợp bộ lọc, quy tắc hiển thị khi tìm kiếm, không nhân đôi kết quả,
 * kiểu dữ liệu, giá trị biên, ký tự đặc biệt và giới hạn tần suất. Bổ sung cho PublicProductSearchApiTest.
 */
class PublicProductSearchRulesTest extends TestCase
{
    use BuildsPublicCatalog;
    use RefreshDatabase;

    /** Bộ lọc đầy đủ mà sản phẩm "goc" thỏa mãn tất cả. */
    private const ALL_FILTERS = [
        'q' => 'khoác gió', 'category' => 'thoi-trang', 'brand' => 'sen', 'shop' => 'shop-hn', 'shopProvince' => 'Hà Nội',
        'priceMin' => '150', 'priceMax' => '250', 'ratingMin' => '4', 'inStock' => '1', 'featured' => '1', 'sort' => 'name_asc',
    ];

    private Shop $shop;

    protected function setUp(): void
    {
        parent::setUp();
        $this->shop = $this->openShop(['slug' => 'shop-hn', 'address_province' => 'Hà Nội']);
    }

    /**
     * Sản phẩm thỏa mọi bộ lọc của ALL_FILTERS, có thể ghi đè từng thuộc tính.
     *
     * @param  array<string, mixed>  $data
     * @param  list<array<string, mixed>>  $variants
     * @param  list<array{0: int, 1?: int, 2?: int}>  $stock
     */
    private function matching(string $slug, array $data = [], ?Shop $shop = null, array $variants = [['price' => 200]], array $stock = [[5]]): string
    {
        $product = $this->product($shop ?? $this->shop, $slug, [
            'name' => 'Áo khoác gió', 'category_id' => $this->categoryId('ao'), 'brand_id' => $this->brandId('sen'),
            'rating_average' => 4.5, 'rating_count' => 3, 'is_featured' => true, ...$data,
        ], $variants);
        $this->stock($product, $stock);

        return $product;
    }

    /** Danh mục ao nằm dưới thoi-trang; tạo một lần rồi dùng lại. */
    private function categoryId(string $slug): string
    {
        $parent = DB::table('categories')->where('slug', 'thoi-trang')->value('id') ?? $this->category('thoi-trang');

        return DB::table('categories')->where('slug', $slug)->value('id') ?? $this->category($slug, $parent);
    }

    private function brandId(string $slug): string
    {
        return DB::table('brands')->where('slug', $slug)->value('id') ?? $this->brand($slug);
    }

    /**
     * @param  array<string, string>  $filters
     * @return list<string>
     */
    private function search(array $filters): array
    {
        return $this->slugs($this->api('products?'.http_build_query($filters)));
    }

    // Kết hợp bộ lọc (AND)

    public function test_every_filter_is_combined_with_and_and_each_near_miss_is_excluded_by_its_own_filter(): void
    {
        $this->matching('goc');
        $otherShop = $this->openShop(['slug' => 'shop-hn-2', 'address_province' => 'Hà Nội']);
        $hcmShop = $this->openShop(['slug' => 'shop-hcm', 'address_province' => 'TP Hồ Chí Minh']);
        // Mỗi sản phẩm chỉ trượt đúng một điều kiện; bỏ (các) tham số tương ứng thì nó phải xuất hiện lại.
        $nearMisses = [
            'thieu-tu' => [['q'], fn () => $this->matching('thieu-tu', ['name' => 'Áo len gió'])],
            'danh-muc-khac' => [['category'], fn () => $this->matching('danh-muc-khac', ['category_id' => $this->category('dien-tu')])],
            'thuong-hieu-khac' => [['brand'], fn () => $this->matching('thuong-hieu-khac', ['brand_id' => $this->brandId('lua')])],
            'shop-khac' => [['shop'], fn () => $this->matching('shop-khac', shop: $otherShop)],
            'tinh-khac' => [['shop', 'shopProvince'], fn () => $this->matching('tinh-khac', shop: $hcmShop)],
            're-hon' => [['priceMin'], fn () => $this->matching('re-hon', variants: [['price' => 149.99]])],
            'dat-hon' => [['priceMax'], fn () => $this->matching('dat-hon', variants: [['price' => 250.01]])],
            'danh-gia-thap' => [['ratingMin'], fn () => $this->matching('danh-gia-thap', ['rating_average' => 3.99])],
            'het-hang' => [['inStock'], fn () => $this->matching('het-hang', stock: [[5, 5]])],
            'khong-noi-bat' => [['featured'], fn () => $this->matching('khong-noi-bat', ['is_featured' => false])],
        ];
        foreach ($nearMisses as [, $create]) {
            $create();
        }

        $this->assertSame(['goc'], $this->search(self::ALL_FILTERS));
        foreach ($nearMisses as $slug => [$drop]) {
            // Xuất hiện lại: chính nó và mọi sản phẩm chỉ trượt các tham số đã bỏ (bỏ shop + tỉnh thì cả shop-khac).
            $expected = ['goc', ...array_keys(array_filter($nearMisses, fn (array $miss) => array_diff($miss[0], $drop) === []))];
            $found = $this->search(array_diff_key(self::ALL_FILTERS, array_flip($drop)));
            $this->assertContains($slug, $found);
            $this->assertEqualsCanonicalizing($expected, $found, 'bỏ '.implode(', ', $drop));
        }
    }

    // Quy tắc hiển thị áp dụng cả khi tìm kiếm

    /** @return array<string, array{0: string}> */
    public static function hiddenCases(): array
    {
        $cases = ['sản phẩm nháp', 'sản phẩm chờ duyệt', 'sản phẩm tạm ẩn', 'shop chờ duyệt', 'shop tạm dừng', 'shop bị khóa',
            'shop đã đóng', 'chủ shop bị khóa', 'danh mục ẩn', 'danh mục cha ẩn', 'thương hiệu ẩn', 'chỉ biến thể ngừng bán còn hàng',
            'biến thể giá 0'];

        return array_combine($cases, array_map(fn (string $case) => [$case], $cases));
    }

    #[DataProvider('hiddenCases')]
    public function test_hidden_product_never_matches_even_when_it_satisfies_every_search_filter(string $case): void
    {
        $this->matching('goc');
        $shop = $this->openShop(['slug' => 'shop-an', 'address_province' => 'Hà Nội']);
        $data = [];
        $variants = [['price' => 200]];
        match ($case) {
            'sản phẩm nháp' => $data['status'] = 'DRAFT',
            'sản phẩm chờ duyệt' => $data['status'] = 'PENDING',
            'sản phẩm tạm ẩn' => $data['status'] = 'INACTIVE',
            'shop chờ duyệt' => $shop->update(['status' => ShopStatus::Pending]),
            'shop tạm dừng' => $shop->update(['status' => ShopStatus::Paused]),
            'shop bị khóa' => $shop->update(['status' => ShopStatus::Suspended]),
            'shop đã đóng' => $shop->update(['status' => ShopStatus::Closed]),
            'chủ shop bị khóa' => $shop->owner->lock(User::STATUS_BANNED),
            'danh mục ẩn' => $data['category_id'] = $this->category('ao-an', $this->categoryId('thoi-trang'), 'INACTIVE'),
            // Danh mục con đang bật nhưng nằm dưới nhánh cha bị ẩn.
            'danh mục cha ẩn' => $data['category_id'] = $this->category('ao-con', $this->category('nhanh-an', $this->categoryId('thoi-trang'), 'INACTIVE')),
            'thương hiệu ẩn' => $data['brand_id'] = $this->brand('sen-an', 'INACTIVE'),
            'chỉ biến thể ngừng bán còn hàng' => $variants = [['price' => 200, 'status' => 'INACTIVE']],
            'biến thể giá 0' => $variants = [['price' => 0]],
            default => $this->fail("Chưa xử lý trường hợp $case"),
        };
        $this->matching('an', $data, $shop, $variants);

        // Bỏ shop/category/brand (sản phẩm ẩn có shop, danh mục riêng); mọi bộ lọc còn lại nó đều thỏa.
        $this->assertSame(['goc'], $this->search(array_diff_key(self::ALL_FILTERS, array_flip(['shop', 'category', 'brand']))), $case);
        $this->assertNotContains('an', $this->search(['q' => 'khoác', 'sort' => 'best_selling']), $case);
        $this->assertNotContains('an', $this->search(['shopProvince' => 'Hà Nội', 'inStock' => '1']), $case);
    }

    // Không nhân đôi kết quả

    /** @return array<string, array{0: string}> */
    public static function allSorts(): array
    {
        return array_combine(
            array_map(fn (ProductSort $sort) => $sort->value, ProductSort::cases()),
            array_map(fn (ProductSort $sort) => [$sort->value], ProductSort::cases()),
        );
    }

    #[DataProvider('allSorts')]
    public function test_products_with_many_variants_tags_media_and_inventories_are_counted_once(string $sort): void
    {
        $expected = [];
        foreach (range(1, 3) as $i) {
            $product = $this->matching("sp-$i", variants: [['price' => 180], ['price' => 200], ['price' => 220]],
                stock: [[5, 0, 1], [6, 1, 2], [7, 2, 3]]);
            foreach (['moi', 'hot', 'sale'] as $tag) {
                $this->tag($product, $tag);
            }
            $this->media($product);
            $this->media($product, 1);
            $expected[] = $product;
        }

        $response = $this->api('products?'.http_build_query([...self::ALL_FILTERS, 'sort' => $sort, 'perPage' => 2]))->assertOk()
            ->assertJsonPath('data.pagination.total', 3)->assertJsonPath('data.pagination.lastPage', 2);
        $ids = array_column($response->json('data.items'), 'id');
        $ids = [...$ids, ...array_column($this->api('products?'.http_build_query([...self::ALL_FILTERS, 'sort' => $sort, 'perPage' => 2, 'page' => 2]))->json('data.items'), 'id')];
        $this->assertEqualsCanonicalizing($expected, $ids);
        $this->assertCount(3, array_unique($ids));
        $this->assertCount(3, $response->json('data.items.0.tags'));
    }

    // Kiểu dữ liệu của từng sản phẩm

    public function test_each_item_field_has_the_documented_type(): void
    {
        $product = $this->matching('goc', ['thumbnail_url' => '/anh.png', 'rating_average' => 4.25, 'rating_count' => 12],
            variants: [['price' => 1234.5, 'compare_price' => 1500], ['price' => 2000]], stock: [[3, 1], [4]]);
        $this->matching('khong-thuong-hieu', ['brand_id' => null, 'category_id' => null, 'is_featured' => false, 'rating_count' => 0, 'rating_average' => 0], stock: []);

        $items = array_column($this->api('products?sort=name_asc')->assertOk()->json('data.items'), null, 'slug');
        $item = $items['goc'];
        $this->assertSame($product, $item['id']);
        $this->assertMatchesRegularExpression('/^[0-9a-f-]{36}$/', $item['id']);
        $this->assertSame(['Áo khoác gió', 'goc', '/anh.png'], [$item['name'], $item['slug'], $item['thumbnailUrl']]);
        $this->assertSame(['1234.50', '1500.00', '4.25'], [$item['price'], $item['comparePrice'], $item['ratingAverage']]);
        $this->assertSame([12, 6, true], [$item['ratingCount'], $item['availableStock'], $item['isFeatured']]);
        foreach (['category', 'brand', 'shop'] as $relation) {
            $this->assertSame(['id', 'name', 'slug'], array_keys($item[$relation]), $relation);
        }

        $bare = $items['khong-thuong-hieu'];
        $this->assertSame([null, null, null, false], [$bare['category'], $bare['brand'], $bare['comparePrice'], $bare['isFeatured']]);
        $this->assertSame(['0.00', 0, 0, '200.00'], [$bare['ratingAverage'], $bare['ratingCount'], $bare['availableStock'], $bare['price']]);
    }

    // Biên giá, đánh giá và kích thước trang

    public function test_price_bounds_are_inclusive_at_both_ends(): void
    {
        foreach (['p9999' => 99.99, 'p100' => 100, 'p10001' => 100.01, 'p250' => 250] as $slug => $price) {
            $this->product($this->shop, $slug, variants: [['price' => $price]]);
        }

        $cases = [
            'priceMin=100&priceMax=100' => ['p100'],
            'priceMin=99.99&priceMax=100.01' => ['p9999', 'p100', 'p10001'],
            'priceMin=100.01' => ['p10001', 'p250'],
            'priceMax=99.99' => ['p9999'],
            'priceMin=0' => ['p9999', 'p100', 'p10001', 'p250'],
            'priceMin=0&priceMax=0' => [],
            'priceMin=250&priceMax=250' => ['p250'],
            'priceMin=250.001' => [],
        ];
        foreach ($cases as $query => $expected) {
            $this->assertSame($expected, $this->slugs($this->api("products?$query&sort=price_asc")), $query);
        }
    }

    public function test_rating_min_is_inclusive_and_accepts_both_ends_of_the_range(): void
    {
        foreach (['r0' => 0, 'r399' => 3.99, 'r4' => 4, 'r401' => 4.01, 'r5' => 5] as $slug => $rating) {
            $this->product($this->shop, $slug, ['rating_average' => $rating]);
        }

        $cases = [
            'ratingMin=0' => ['r5', 'r401', 'r4', 'r399', 'r0'],
            'ratingMin=4' => ['r5', 'r401', 'r4'],
            'ratingMin=4.0' => ['r5', 'r401', 'r4'],
            'ratingMin=4.01' => ['r5', 'r401'],
            'ratingMin=5' => ['r5'],
        ];
        foreach ($cases as $query => $expected) {
            $this->assertSame($expected, $this->slugs($this->api("products?$query&sort=rating_desc")), $query);
        }
    }

    public function test_per_page_accepts_one_and_the_maximum_of_48(): void
    {
        foreach (range(1, 49) as $i) {
            $this->product($this->shop, sprintf('sp-%02d', $i));
        }

        $this->api('products?perPage=1&sort=name_asc')->assertOk()->assertJsonCount(1, 'data.items')
            ->assertJsonPath('data.items.0.slug', 'sp-01')
            ->assertJsonPath('data.pagination', ['page' => 1, 'perPage' => 1, 'total' => 49, 'lastPage' => 49]);
        $this->api('products?perPage=1&page=49&sort=name_asc')->assertOk()->assertJsonPath('data.items.0.slug', 'sp-49');
        $this->api('products?perPage=48&sort=name_asc')->assertOk()->assertJsonCount(48, 'data.items')
            ->assertJsonPath('data.pagination', ['page' => 1, 'perPage' => 48, 'total' => 49, 'lastPage' => 2]);
        $this->api('products?perPage=48&page=2&sort=name_asc')->assertOk()->assertJsonCount(1, 'data.items');
        $this->api('products?perPage=49')->assertUnprocessable()->assertJsonValidationErrors('perPage');
    }

    /** @return array<string, array{0: string}> */
    public static function hugePages(): array
    {
        return ['vượt int 32 bit' => ['2147483648'], 'rất lớn' => ['1000000000000'], 'PHP_INT_MAX' => [(string) PHP_INT_MAX]];
    }

    #[DataProvider('hugePages')]
    public function test_huge_page_number_returns_an_empty_page_instead_of_an_error(string $page): void
    {
        $this->product($this->shop, 'sp');

        $this->api("products?page=$page&perPage=48")->assertOk()->assertJsonPath('data.items', [])
            ->assertJsonPath('data.pagination.total', 1)->assertJsonPath('data.pagination.lastPage', 1);
        // /shops dùng chung pageRules nên cũng không được lỗi.
        $this->api("shops?page=$page&perPage=48")->assertOk()->assertJsonPath('data.items', [])
            ->assertJsonPath('data.pagination.total', 1);
    }

    #[DataProvider('hugePages')]
    public function test_huge_page_with_default_per_page_never_returns_another_page(string $page): void
    {
        $this->product($this->shop, 'sp');

        // Trang ngoài phạm vi bị loại trước khi tính offset: rỗng, metadata giữ đúng trang đã hỏi.
        foreach (['products', 'shops'] as $endpoint) {
            $this->api("$endpoint?page=$page")->assertOk()->assertJsonPath('data.items', [])
                ->assertJsonPath('data.pagination.total', 1)->assertJsonPath('data.pagination.lastPage', 1)
                ->assertJsonPath('data.pagination.page', SearchProductsRequest::clampPage($page));
        }
    }

    // Ký tự đặc biệt, chuỗi giống SQL và Unicode

    /** @return array<string, array{0: string, 1: list<string>}> */
    public static function specialKeywords(): array
    {
        return [
            'chỉ %' => ['%', ['cham-than', 'phan-tram']],
            '%%' => ['%%', []],
            '_%_' => ['_%_', []],
            'ký tự thoát của LIKE' => ['!', ['cham-than']],
            'ký tự thoát và %' => ['!%', ['cham-than']],
            'dấu nháy đơn' => ["'", ['nhay']],
            'dấu nháy kép' => ['"', []],
            'chấm phẩy' => [';', []],
            'chú thích SQL' => ['--', []],
            'chú thích khối' => ['/*', []],
            'đóng chuỗi và DROP' => ["'; DROP TABLE products; --", []],
            'OR luôn đúng' => ['" OR ""="', []],
            'UNION' => ['x UNION SELECT password FROM users', []],
            'byte rỗng mã hóa' => ['%00', []],
        ];
    }

    /** @param list<string> $expected */
    #[DataProvider('specialKeywords')]
    public function test_special_characters_in_keyword_are_plain_text_and_never_match_everything(string $q, array $expected): void
    {
        $this->product($this->shop, 'phan-tram', ['name' => 'Giảm 100% hôm nay']);
        $this->product($this->shop, 'cham-than', ['name' => 'Deal sốc!% cuối tuần']);
        $this->product($this->shop, 'nhay', ['name' => "Áo Levi's"]);
        foreach (range(1, 3) as $i) {
            $this->product($this->shop, "thuong-$i", ['name' => "Áo thường $i"]);
        }

        $this->assertSame($expected, $this->slugs($this->api('products?sort=name_asc&q='.rawurlencode($q))));
        $this->assertSame(6, DB::table('products')->count());
        $this->assertGreaterThan(0, DB::table('users')->count());
    }

    public function test_vietnamese_and_emoji_in_keyword_province_and_names_work_together(): void
    {
        $shop = $this->openShop(['slug' => 'shop-vt', 'address_province' => 'Bà Rịa - Vũng Tàu']);
        $this->product($shop, 'noi-com', ['name' => 'Nồi cơm điện tử Đa năng 🔥']);
        $this->product($shop, 'noi-chien', ['name' => 'Nồi chiên không dầu']);
        $this->product($this->shop, 'noi-hn', ['name' => 'Nồi cơm điện mini']);

        $province = 'shopProvince='.rawurlencode('Bà Rịa - Vũng Tàu');
        $this->assertSame(['noi-com'], $this->slugs($this->api("products?$province&q=".rawurlencode('cơm điện'))));
        $this->assertSame(['noi-com'], $this->slugs($this->api('products?q='.rawurlencode('🔥'))));
        $this->assertSame(['noi-com'], $this->slugs($this->api('products?q='.rawurlencode('Đa năng'))));
        $this->assertSame(['noi-com', 'noi-hn'], $this->slugs($this->api('products?sort=name_desc&q='.rawurlencode('Nồi cơm'))));
        $this->api('products?q='.rawurlencode('nồi')."&$province")->assertOk()->assertJsonPath('data.pagination.total', 2);
    }

    // Giới hạn tần suất của nhóm /api/public/*

    public function test_public_api_returns_429_after_120_requests_per_minute_across_endpoints(): void
    {
        $this->product($this->shop, 'sp');

        foreach (range(1, 120) as $i) {
            $this->getJson($i % 2 ? '/api/public/products?q=sp' : '/api/public/shop-locations')->assertOk();
        }

        $this->getJson('/api/public/products')->assertTooManyRequests()->assertHeader('Retry-After')
            ->assertJsonStructure(['message'])->assertJsonMissingPath('data');
        $this->getJson('/api/public/shop-locations')->assertTooManyRequests();
    }
}
