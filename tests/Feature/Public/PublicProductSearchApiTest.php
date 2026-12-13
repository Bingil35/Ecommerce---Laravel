<?php

namespace Tests\Feature\Public;

use App\Models\Shop;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Feature\Public\Concerns\BuildsPublicCatalog;
use Tests\TestCase;

/**
 * GET /api/public/products: tìm theo từ khóa, lọc giá/đánh giá/tồn kho, sắp xếp và phân trang ổn định (SCRUM-75).
 * Bộ kiểm thử đầy đủ thuộc SCRUM-77; ở đây chỉ phủ các quy tắc cốt lõi.
 */
class PublicProductSearchApiTest extends TestCase
{
    use BuildsPublicCatalog;
    use RefreshDatabase;

    private Shop $shop;

    protected function setUp(): void
    {
        parent::setUp();
        $this->shop = $this->openShop(['slug' => 'shop-mo']);
    }

    /** @param list<array{0: int, 1?: int, 2?: int}> $stock [quantity, reserved, sold] theo thứ tự sku của biến thể */
    private function stock(string $product, array $stock): void
    {
        $variants = DB::table('product_variants')->where('product_id', $product)->orderBy('sku')->pluck('id');
        foreach ($stock as $i => $row) {
            $this->insertRow('inventories', ['variant_id' => $variants[$i], 'quantity' => $row[0],
                'reserved_quantity' => $row[1] ?? 0, 'sold_quantity' => $row[2] ?? 0]);
        }
    }

    // Từ khóa

    public function test_keyword_requires_every_term_and_ignores_surrounding_spaces(): void
    {
        $this->product($this->shop, 'ao-thun', ['name' => 'Áo thun cotton trắng']);
        $this->product($this->shop, 'ao-so-mi', ['name' => 'Áo sơ mi trắng']);
        $this->product($this->shop, 'quan', ['name' => 'Quần thun']);

        $this->assertSame(['ao-thun'], $this->slugs($this->api('products?q='.rawurlencode('  thun   trắng '))));
        $this->assertSame(['ao-so-mi', 'ao-thun'], $this->slugs($this->api('products?q='.rawurlencode('trắng'))));
        $this->assertSame(['quan', 'ao-so-mi', 'ao-thun'], $this->slugs($this->api('products?q='.rawurlencode('   '))));
        $this->api('products?q=COTTON')->assertJsonPath('data.pagination.total', 1);
    }

    public function test_like_wildcards_in_keyword_are_matched_literally(): void
    {
        $this->product($this->shop, 'giam-50', ['name' => 'Giảm 50% áo']);
        $this->product($this->shop, 'gach-duoi', ['name' => 'Mã a_b']);
        $this->product($this->shop, 'cham-than', ['name' => 'Hot! sale']);
        $this->product($this->shop, 'gach-cheo', ['name' => 'Ổ C:\\data']);
        $this->product($this->shop, 'thuong', ['name' => 'Giảm 500 ab']);

        foreach (['%' => ['giam-50'], '50%' => ['giam-50'], '_' => ['gach-duoi'], 'a_b' => ['gach-duoi'],
            '!' => ['cham-than'], '\\' => ['gach-cheo'], "' OR '1'='1" => []] as $q => $expected) {
            $this->assertSame($expected, $this->slugs($this->api('products?q='.rawurlencode($q))), $q);
        }
    }

    public function test_hidden_products_never_match_a_keyword_or_their_own_filters(): void
    {
        $category = $this->category('ao');
        $pending = Shop::factory()->create(['slug' => 'shop-cho']);
        $this->product($this->shop, 'an', ['name' => 'Áo ẩn', 'status' => 'INACTIVE', 'category_id' => $category]);
        $this->product($pending, 'cho-duyet', ['name' => 'Áo chờ', 'category_id' => $category]);
        $this->product($this->shop, 'het-bien-the', ['name' => 'Áo tắt', 'category_id' => $category], [['price' => 10, 'status' => 'INACTIVE']]);
        $this->product($this->shop, 'hien', ['name' => 'Áo hiện', 'category_id' => $category]);

        $this->assertSame(['hien'], $this->slugs($this->api('products?q='.rawurlencode('Áo').'&category=ao&shop=shop-mo&sort=name_asc')));
    }

    // Bộ lọc

    public function test_multiple_brands_are_combined_and_unknown_ones_are_dropped(): void
    {
        $sen = $this->brand('sen');
        $lua = $this->brand('lua');
        $this->product($this->shop, 'sen', ['brand_id' => $sen]);
        $this->product($this->shop, 'lua', ['brand_id' => $lua]);
        $this->product($this->shop, 'khac', ['brand_id' => $this->brand('khac')]);

        $this->assertSame(['lua', 'sen'], $this->slugs($this->api('products?brand=sen,lua')));
        $this->assertSame(['lua', 'sen'], $this->slugs($this->api('products?brand='.rawurlencode(" sen , $lua ,khong-co"))));
        $this->api('products?brand=khong-co,cung-khong')->assertNotFound()->assertExactJson(['message' => 'Không tìm thấy thương hiệu.']);
    }

    public function test_price_range_uses_the_cheapest_sellable_variant(): void
    {
        // Giá công khai = min giá biến thể ACTIVE có giá > 0; biến thể tắt rẻ hơn không được tính.
        $this->product($this->shop, 'p100', variants: [['price' => 300], ['price' => 100], ['price' => 5, 'status' => 'INACTIVE']]);
        $this->product($this->shop, 'p250', variants: [['price' => 250]]);
        $this->product($this->shop, 'p99', variants: [['price' => 99.99]]);

        $this->assertSame(['p250', 'p100'], $this->slugs($this->api('products?priceMin=100')));
        $this->assertSame(['p99', 'p100'], $this->slugs($this->api('products?priceMax=100')));
        $this->assertSame(['p100'], $this->slugs($this->api('products?priceMin=100&priceMax=100')));
        $this->assertSame([], $this->slugs($this->api('products?priceMax=5')));
        $this->api('products?priceMin=100&priceMax=100')->assertJsonPath('data.items.0.price', '100.00')
            ->assertJsonPath('data.pagination.total', 1);
        $this->api('products?priceMin=101&priceMax=100')->assertUnprocessable()
            ->assertJsonPath('errors.priceMax.0', 'Giá tối đa phải lớn hơn hoặc bằng giá tối thiểu.');
    }

    public function test_rating_featured_and_in_stock_filters(): void
    {
        $a = $this->product($this->shop, 'a', ['rating_average' => 4.5, 'is_featured' => true], [['price' => 10], ['price' => 20]]);
        $b = $this->product($this->shop, 'b', ['rating_average' => 3.99], [['price' => 10], ['price' => 20, 'status' => 'INACTIVE']]);
        $this->product($this->shop, 'c', ['rating_average' => 5]);
        $this->stock($a, [[5, 5], [3, 1]]);   // biến thể thứ hai còn 2
        $this->stock($b, [[4, 9], [100, 0]]); // chỉ biến thể tắt còn hàng: coi là hết

        $this->assertSame(['c', 'a'], $this->slugs($this->api('products?ratingMin=4')));
        $this->assertSame(['c'], $this->slugs($this->api('products?ratingMin=5')));
        foreach (['true', '1'] as $value) {
            $this->assertSame(['a'], $this->slugs($this->api("products?inStock=$value")), $value);
            $this->assertSame(['a'], $this->slugs($this->api("products?featured=$value")), $value);
        }
        foreach (['false', '0'] as $value) {
            $this->assertSame(['c', 'b'], $this->slugs($this->api("products?inStock=$value")), $value);
            $this->assertSame(['c', 'b'], $this->slugs($this->api("products?featured=$value")), $value);
        }
        $this->api('products?inStock=true')->assertJsonPath('data.items.0.availableStock', 2);
    }

    // Sắp xếp và phân trang

    /** @return array<string, array{0: string, 1: list<string>}> */
    public static function sorts(): array
    {
        return [
            'mặc định' => ['', ['e', 'd', 'c', 'b', 'a']],
            'newest' => ['newest', ['e', 'd', 'c', 'b', 'a']],
            'price_asc' => ['price_asc', ['c', 'a', 'b', 'd', 'e']],
            'price_desc' => ['price_desc', ['e', 'd', 'b', 'a', 'c']],
            'name_asc' => ['name_asc', ['a', 'b', 'c', 'd', 'e']],
            'name_desc' => ['name_desc', ['e', 'd', 'c', 'b', 'a']],
            'rating_desc' => ['rating_desc', ['d', 'a', 'b', 'c', 'e']],
            'best_selling' => ['best_selling', ['b', 'e', 'a', 'c', 'd']],
        ];
    }

    #[DataProvider('sorts')]
    public function test_each_sort_order_is_applied(string $sort, array $expected): void
    {
        $data = [
            'a' => [['name' => 'An', 'rating_average' => 4, 'rating_count' => 10], [['price' => 200], ['price' => 500]], [[0, 0, 3], [0, 0, 4]]],
            'b' => [['name' => 'Bình', 'rating_average' => 4, 'rating_count' => 2], [['price' => 300]], [[0, 0, 20]]],
            // Biến thể giá 1 đã tắt: không tính vào giá.
            'c' => [['name' => 'Cúc', 'rating_average' => 3], [['price' => 150], ['price' => 1, 'status' => 'INACTIVE']], [[0, 0, 6], [0, 0, 0]]],
            'd' => [['name' => 'Dung', 'rating_average' => 5], [['price' => 400]], []],
            // Lượt bán của biến thể đã ngừng bán vẫn tính vào bán chạy.
            'e' => [['name' => 'Én'], [['price' => 900], ['price' => 50, 'status' => 'ARCHIVED']], [[0, 0, 1], [0, 0, 9]]],
        ];
        foreach ($data as $slug => [$product, $variants, $stock]) {
            $this->stock($this->product($this->shop, $slug, $product, $variants), $stock);
        }

        $this->assertSame($expected, $this->slugs($this->api("products?sort=$sort")));
    }

    /** @return array<string, array{0: string}> */
    public static function sortNames(): array
    {
        return array_map(fn (array $case) => [$case[0]], self::sorts());
    }

    #[DataProvider('sortNames')]
    public function test_pages_never_repeat_or_skip_products_when_sort_keys_tie(string $sort): void
    {
        // Cùng giá, cùng tên, cùng đánh giá, cùng lượt bán, cùng thời điểm tạo: chỉ còn products.id phân định.
        $time = now();
        $ids = [];
        foreach (range(1, 7) as $i) {
            $ids[] = $this->product($this->shop, "sp-$i", ['name' => 'Trùng tên', 'created_at' => $time, 'rating_average' => 4]);
        }
        sort($ids, SORT_STRING);

        $seen = [];
        foreach (range(1, 4) as $page) {
            $response = $this->api("products?sort=$sort&perPage=2&page=$page")->assertOk();
            $seen = [...$seen, ...array_column($response->json('data.items'), 'id')];
        }
        $this->assertSame($ids, $seen);
        $this->api("products?sort=$sort&perPage=2&page=99")->assertOk()->assertJsonPath('data.items', [])
            ->assertJsonPath('data.pagination.total', 7);
    }

    public function test_total_counts_products_once_with_many_variants_and_filters(): void
    {
        foreach (range(1, 3) as $i) {
            $product = $this->product($this->shop, "sp-$i", variants: [['price' => 100], ['price' => 120], ['price' => 140]]);
            $this->stock($product, [[5], [5], [5]]);
        }

        $this->api('products?priceMin=50&inStock=1&sort=price_asc&perPage=2')->assertOk()
            ->assertJsonPath('data.pagination', ['page' => 1, 'perPage' => 2, 'total' => 3, 'lastPage' => 2]);
    }

    public function test_search_query_count_does_not_grow_with_number_of_products(): void
    {
        $brand = $this->brand('sen');
        $category = $this->category('ao');
        $make = function (int $from, int $to) use ($brand, $category) {
            foreach (range($from, $to) as $i) {
                $product = $this->product($this->openShop(), "ao-$i", ['brand_id' => $brand, 'category_id' => $category]);
                $this->stock($product, [[3, 0, $i]]);
            }
        };
        $uri = 'products?q=ao&category=ao&brand=sen&priceMin=1&priceMax=1000&ratingMin=0&inStock=1&sort=best_selling';

        $make(1, 2);
        $few = $this->countQueries($uri);
        $make(3, 20);

        $this->assertSame($few, $this->countQueries($uri));
        $this->assertSame(20, $this->api($uri)->json('data.pagination.total'));
    }

    public function test_best_selling_does_not_expose_sold_or_internal_fields(): void
    {
        $product = $this->product($this->shop, 'sp', variants: [['price' => 100, 'cost_price' => 55]]);
        $this->stock($product, [[10, 3, 777]]);

        $item = $this->api('products?sort=best_selling&inStock=1')->assertOk()->json('data.items.0');
        $forbidden = ['soldQuantity', 'sold_quantity', 'costPrice', 'cost_price', 'reservedQuantity', 'reserved_quantity', 'status'];
        $this->assertSame([], array_values(array_intersect($forbidden, array_keys($item))));
        $this->assertSame(['id', 'name', 'slug'], array_keys($item['shop']));
        $this->assertSame(7, $item['availableStock']);
    }
}
