<?php

namespace Tests\Feature\Public;

use App\Http\Requests\Shop\SaveShopRequest;
use App\Models\Shop;
use Illuminate\Foundation\Testing\RefreshDatabase;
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
            // Mặc định là relevance: giá thấp nhất tăng dần.
            'mặc định' => ['', ['c', 'a', 'b', 'd', 'e']],
            'relevance' => ['relevance', ['c', 'a', 'b', 'd', 'e']],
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

    public function test_relevance_is_the_default_and_ignores_the_keyword_score(): void
    {
        $this->product($this->shop, 'dat', ['name' => 'Áo khoác'], [['price' => 300]]);
        $this->product($this->shop, 're', ['name' => 'Áo khoác áo'], [['price' => 100]]);
        $this->product($this->shop, 'vua', ['name' => 'Quần'], [['price' => 200]]);

        $this->assertSame(['re', 'vua', 'dat'], $this->slugs($this->getJson('/api/public/products')));
        $this->assertSame(['re', 'vua', 'dat'], $this->slugs($this->api('products?sort=relevance')));
        $this->assertSame(['re', 'dat'], $this->slugs($this->api('products?sort=relevance&q='.rawurlencode('khoác'))));
    }

    public function test_shop_province_filter_trims_and_combines_with_other_filters(): void
    {
        $this->shop->forceFill(['address_province' => '  Hà Nội '])->save();
        $hcm = $this->openShop(['slug' => 'shop-hcm', 'address_province' => 'TP Hồ Chí Minh']);
        $pending = Shop::factory()->create(['slug' => 'shop-cho', 'address_province' => 'Hà Nội']);
        $category = $this->category('ao');
        $this->product($this->shop, 'hn-re', ['category_id' => $category], [['price' => 50]]);
        $this->product($this->shop, 'hn-dat', ['category_id' => $category], [['price' => 500]]);
        $this->product($this->shop, 'hn-khac');
        $this->product($hcm, 'hcm', ['category_id' => $category]);
        $this->product($pending, 'cho-duyet', ['category_id' => $category]);

        $this->assertSame(['hn-khac', 'hn-dat', 'hn-re'], $this->slugs($this->api('products?shopProvince='.rawurlencode('  Hà Nội  '))));
        $this->assertSame(['hn-dat'], $this->slugs($this->api('products?shopProvince='.rawurlencode('Hà Nội').'&category=ao&priceMin=100')));
        $this->assertSame(['hcm'], $this->slugs($this->api('products?shopProvince='.rawurlencode('TP Hồ Chí Minh'))));
        $this->assertSame([], $this->slugs($this->api('products?shopProvince='.rawurlencode('Đà Nẵng'))));
        $this->api('products?shopProvince=')->assertOk()->assertJsonPath('data.pagination.total', 4);
        $this->api('products?shopProvince='.str_repeat('a', 121))->assertUnprocessable()->assertJsonValidationErrors('shopProvince.0');
    }

    public function test_multiple_categories_match_any_selected_one_including_children(): void
    {
        $ao = $this->category('ao');
        $thun = $this->category('ao-thun', $ao);
        $quan = $this->category('quan');
        $giay = $this->category('giay');
        $sen = $this->brand('sen');
        $this->product($this->shop, 'p-ao', ['category_id' => $ao]);
        $this->product($this->shop, 'p-thun', ['category_id' => $thun, 'brand_id' => $sen]);
        $this->product($this->shop, 'p-quan', ['category_id' => $quan, 'brand_id' => $sen]);
        $this->product($this->shop, 'p-giay', ['category_id' => $giay, 'brand_id' => $sen]);
        $found = fn (string $query): array => collect($this->slugs($this->api("products?$query")))->sort()->values()->all();

        // OR trong nhóm, mục cha gồm cả danh mục con, không trùng khi chọn cả cha lẫn con.
        $this->assertSame(['p-ao', 'p-quan', 'p-thun'], $found('category=ao,quan'));
        $this->assertSame(['p-ao', 'p-thun'], $found('category=ao,ao-thun'));
        $this->assertSame(['p-thun'], $found('category='.rawurlencode(' ao-thun , khong-co ')));
        // AND giữa các nhóm.
        $this->assertSame(['p-quan', 'p-thun'], $found('category=ao,quan&brand=sen'));
        $this->api('products?category=khong-co,khac')->assertNotFound()->assertJsonPath('message', 'Không tìm thấy danh mục.');
    }

    public function test_multiple_shop_provinces_match_any_and_combine_with_other_groups(): void
    {
        $this->shop->forceFill(['address_province' => 'Hà Nội'])->save();
        $hcm = $this->openShop(['slug' => 'shop-hcm', 'address_province' => 'TP Hồ Chí Minh']);
        $hue = $this->openShop(['slug' => 'shop-hue', 'address_province' => 'Huế, cũ']);
        $sen = $this->brand('sen');
        $this->product($this->shop, 'hn');
        $this->product($hcm, 'hcm', ['brand_id' => $sen]);
        $this->product($hue, 'hue', ['brand_id' => $sen]);
        $found = fn (string $query): array => collect($this->slugs($this->api("products?$query")))->sort()->values()->all();
        $provinces = fn (string ...$names): string => implode('&', array_map(fn ($name) => 'shopProvince[]='.rawurlencode($name), $names));

        $this->assertSame(['hcm', 'hn'], $found($provinces('Hà Nội', ' TP Hồ Chí Minh ')));
        // Tỉnh/thành chứa dấu phẩy vẫn là một giá trị.
        $this->assertSame(['hue'], $found($provinces('Huế, cũ')));
        $this->assertSame(['hue'], $found('shopProvince='.rawurlencode('Huế, cũ')));
        $this->assertSame(['hcm', 'hue'], $found($provinces('Hà Nội', 'TP Hồ Chí Minh', 'Huế, cũ').'&brand=sen'));
        $this->assertSame([], $found($provinces('Đà Nẵng', 'Cần Thơ')));
        $this->api('products?'.$provinces('', ' '))->assertOk()->assertJsonPath('data.pagination.total', 3);
    }

    public function test_available_stock_never_goes_negative_and_matches_in_stock(): void
    {
        $sat = $this->product($this->shop, 'sat-nut', variants: [['price' => 10], ['price' => 20], ['price' => 30, 'status' => 'INACTIVE']]);
        $this->stock($sat, [[10, 9], [3, 5], [100, 0]]); // 1 + 0 (không âm) ; biến thể tắt bỏ qua
        $het = $this->product($this->shop, 'het', variants: [['price' => 10]]);
        $this->stock($het, [[4, 4]]);
        $this->product($this->shop, 'chua-kho');

        $items = collect($this->api('products')->json('data.items'))->pluck('availableStock', 'slug');
        $this->assertSame(['chua-kho' => 0, 'het' => 0, 'sat-nut' => 1], $items->all());
        $this->assertSame(['sat-nut'], $this->slugs($this->api('products?inStock=1')));
        $this->assertSame(['chua-kho', 'het'], $this->slugs($this->api('products?inStock=0')));
    }

    public function test_shop_locations_count_open_shops_and_public_products_per_trimmed_province(): void
    {
        $this->shop->forceFill(['address_province' => 'Hà Nội'])->save();
        $second = $this->openShop(['slug' => 'hn-2', 'address_province' => ' Hà Nội  ']);
        $hcm = $this->openShop(['slug' => 'hcm', 'address_province' => 'TP Hồ Chí Minh']);
        $this->openShop(['slug' => 'trong', 'address_province' => '   ']);
        $this->openShop(['slug' => 'khong-tinh', 'address_province' => null]);
        $this->openShop(['slug' => 'an-giang', 'address_province' => 'An Giang']);
        // Dài đúng giới hạn lưu ở shop (120 ký tự, có dấu): vẫn phải lọc lại được bằng giá trị API trả về.
        $long = 'Xứ '.str_repeat('Đoài', 29).'n';
        $this->assertSame(SaveShopRequest::ADDRESS_PROVINCE_MAX, mb_strlen($long));
        $far = $this->openShop(['slug' => 'xa', 'address_province' => $long]);
        Shop::factory()->create(['slug' => 'cho', 'address_province' => 'Đà Nẵng']);
        $this->product($this->shop, 'a');
        $this->product($second, 'b');
        $this->product($second, 'nhap', ['status' => 'DRAFT']);
        $this->product($second, 'khong-gia', variants: [['price' => 0]]);
        $this->product($hcm, 'c');
        $this->product($far, 'd');

        $response = $this->api('shop-locations')->assertOk()->assertJsonPath('success', true);
        $this->assertSame([
            ['province' => 'An Giang', 'shopCount' => 1, 'productCount' => 0],
            ['province' => 'Hà Nội', 'shopCount' => 2, 'productCount' => 2],
            ['province' => 'TP Hồ Chí Minh', 'shopCount' => 1, 'productCount' => 1],
            ['province' => $long, 'shopCount' => 1, 'productCount' => 1],
        ], $response->json('data'));

        foreach ($response->json('data') as $location) {
            $this->api('products?shopProvince='.rawurlencode($location['province']))->assertOk()
                ->assertJsonPath('data.pagination.total', $location['productCount']);
        }
    }
}
