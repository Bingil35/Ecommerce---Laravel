<?php

namespace Tests\Feature\Public;

use App\Models\Shop;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Feature\Public\Concerns\BuildsPublicCatalog;
use Tests\TestCase;

/**
 * GET /api/public/products: danh sách sản phẩm công khai, lọc theo danh mục/thương hiệu/shop (SCRUM-73).
 */
class PublicProductApiTest extends TestCase
{
    use BuildsPublicCatalog;
    use RefreshDatabase;

    private const ITEM_FIELDS = ['id', 'name', 'slug', 'thumbnailUrl', 'isFeatured', 'ratingAverage', 'ratingCount',
        'price', 'comparePrice', 'availableStock', 'category', 'brand', 'shop', 'tags'];

    private Shop $shop;

    protected function setUp(): void
    {
        parent::setUp();
        $this->shop = $this->openShop(['shop_name' => 'Shop Mở', 'slug' => 'shop-mo']);
    }

    // Nhóm A: luồng thành công

    public function test_public_products_are_listed_newest_first_with_full_item_structure(): void
    {
        $this->product($this->shop, 'cu');
        $this->product($this->shop, 'moi');

        $response = $this->api('products')->assertOk()
            ->assertJsonPath('success', true)->assertJsonPath('message', 'Lấy danh sách sản phẩm thành công.')
            ->assertJsonStructure(['data' => [
                'items' => ['*' => self::ITEM_FIELDS],
                'pagination' => ['page', 'perPage', 'total', 'lastPage'],
            ]])
            ->assertJsonPath('data.pagination', ['page' => 1, 'perPage' => 24, 'total' => 2, 'lastPage' => 1]);
        $this->assertSame(['moi', 'cu'], $this->slugs($response));
        $this->assertSame(self::ITEM_FIELDS, array_keys($response->json('data.items.0')));
    }

    public function test_filtering_by_parent_category_includes_products_of_all_descendant_categories(): void
    {
        $fashion = $this->category('thoi-trang');
        $shirts = $this->category('ao', $fashion);
        $tees = $this->category('ao-thun', $shirts);
        $this->category('quan', $fashion);
        $this->product($this->shop, 'khan', ['category_id' => $fashion]);
        $this->product($this->shop, 'so-mi', ['category_id' => $shirts]);
        $this->product($this->shop, 'thun-trang', ['category_id' => $tees]);
        $this->product($this->shop, 'tivi', ['category_id' => $this->category('dien-tu')]);

        $this->assertSame(['thun-trang', 'so-mi', 'khan'], $this->slugs($this->api('products?category=thoi-trang')));
        $this->api('products?category=thoi-trang')->assertJsonPath('data.pagination.total', 3);
    }

    public function test_filtering_by_child_category_returns_only_that_branch(): void
    {
        $fashion = $this->category('thoi-trang');
        $shirts = $this->category('ao', $fashion);
        $this->product($this->shop, 'khan', ['category_id' => $fashion]);
        $this->product($this->shop, 'so-mi', ['category_id' => $shirts]);

        $this->assertSame(['so-mi'], $this->slugs($this->api('products?category=ao')));
        $this->api('products?category=ao')->assertJsonPath('data.items.0.category', ['id' => $shirts, 'name' => 'Ao', 'slug' => 'ao']);
    }

    public function test_category_tree_slugs_link_to_matching_product_lists(): void
    {
        // Tiêu chí 2: mỗi slug trong cây danh mục dùng được làm bộ lọc của danh sách sản phẩm.
        $root = $this->category('thoi-trang');
        $child = $this->category('ao', $root);
        $this->product($this->shop, 'so-mi', ['category_id' => $child]);

        $tree = $this->api('categories')->assertOk()->json('data');
        foreach ([$tree[0]['slug'], $tree[0]['children'][0]['slug']] as $slug) {
            $this->assertSame(['so-mi'], $this->slugs($this->api('products?category='.urlencode($slug))), $slug);
        }
    }

    public function test_brand_and_shop_filters_combine(): void
    {
        $brand = $this->brand('sen');
        $other = $this->openShop(['slug' => 'shop-khac']);
        $this->product($this->shop, 'sen-a', ['brand_id' => $brand]);
        $this->product($other, 'sen-b', ['brand_id' => $brand]);
        $this->product($this->shop, 'khong-brand');

        $this->assertSame(['sen-b', 'sen-a'], $this->slugs($this->api('products?brand=sen')));
        $this->assertSame(['sen-a'], $this->slugs($this->api('products?brand=sen&shop=shop-mo')));
        $this->assertSame(['khong-brand', 'sen-a'], $this->slugs($this->api('products?shop=shop-mo')));
    }

    // Nhóm B: quy tắc hiển thị

    /** @return array<string, array{0: string}> */
    public static function nonActiveProductStatuses(): array
    {
        return array_map(fn (string $status) => [$status],
            array_combine($statuses = ['DRAFT', 'PENDING', 'REJECTED', 'INACTIVE', 'HIDDEN', 'DISCONTINUED', 'ARCHIVED'], $statuses));
    }

    #[DataProvider('nonActiveProductStatuses')]
    public function test_product_that_is_not_active_is_not_listed_publicly(string $status): void
    {
        $category = $this->category('ao');
        $this->product($this->shop, 'an', ['status' => $status, 'category_id' => $category, 'is_featured' => true]);
        $this->product($this->shop, 'hien');

        foreach (['products', 'products?category=ao', 'products?featured=1', 'products?shop=shop-mo'] as $uri) {
            $this->assertNotContains('an', $this->slugs($this->api($uri)), $uri);
        }
        $this->api('products?category=ao')->assertJsonPath('data.pagination.total', 0);
        $this->api('shops/shop-mo')->assertJsonPath('data.productCount', 1);
    }

    public function test_products_in_inactive_category_or_under_inactive_parent_are_hidden(): void
    {
        $hiddenParent = $this->category('an', status: 'INACTIVE');
        $orphanedChild = $this->category('con-cua-an', $hiddenParent);
        $this->product($this->shop, 'trong-danh-muc-an', ['category_id' => $hiddenParent]);
        $this->product($this->shop, 'trong-danh-muc-con', ['category_id' => $orphanedChild]);
        $this->product($this->shop, 'hien');

        $this->assertSame(['hien'], $this->slugs($this->api('products')));
        $this->api('products?category=con-cua-an')->assertNotFound()->assertExactJson(['message' => 'Không tìm thấy danh mục.']);
    }

    public function test_inactive_variants_do_not_affect_price_stock_or_payload(): void
    {
        $product = $this->product($this->shop, 'ao', variants: [
            ['price' => 200, 'compare_price' => 250],
            ['price' => 5, 'status' => 'INACTIVE'],
            ['price' => 7, 'status' => 'ARCHIVED'],
        ]);
        $variants = DB::table('product_variants')->where('product_id', $product)->orderBy('sku')->pluck('id');
        foreach ($variants as $i => $variant) {
            $this->insertRow('inventories', ['variant_id' => $variant, 'quantity' => [3, 100, 100][$i]]);
        }

        $this->api('products')->assertOk()
            ->assertJsonPath('data.items.0.price', '200.00')
            ->assertJsonPath('data.items.0.comparePrice', '250.00')
            ->assertJsonPath('data.items.0.availableStock', 3)
            ->assertJsonMissingPath('data.items.0.variants');
    }

    // Nhóm C: validation và luồng lỗi

    /** @return array<string, array{0: string, 1: string}> */
    public static function invalidQueries(): array
    {
        return [
            'page âm' => ['page=-1', 'page'],
            'page bằng 0' => ['page=0', 'page'],
            'page chữ' => ['page=abc', 'page'],
            'page tràn số' => ['page=99999999999999999999', 'page'],
            'perPage âm' => ['perPage=-1', 'perPage'],
            'perPage bằng 0' => ['perPage=0', 'perPage'],
            'perPage vượt tối đa' => ['perPage=49', 'perPage'],
            'perPage chữ' => ['perPage=abc', 'perPage'],
            'featured không phải 0/1' => ['featured=maybe', 'featured'],
            'featured chữ lạ' => ['featured=yes', 'featured'],
            'inStock không phải boolean' => ['inStock=maybe', 'inStock'],
            'sort ngoài whitelist' => ['sort=price', 'sort'],
            'sort chèn SQL' => ['sort='.rawurlencode('name_asc; drop table products'), 'sort'],
            'priceMin âm' => ['priceMin=-1', 'priceMin'],
            'priceMax chữ' => ['priceMax=abc', 'priceMax'],
            'priceMin lớn hơn priceMax' => ['priceMin=200&priceMax=100', 'priceMax'],
            'ratingMin vượt 5' => ['ratingMin=5.1', 'ratingMin'],
            'ratingMin âm' => ['ratingMin=-0.5', 'ratingMin'],
            'q quá 100 ký tự' => ['q='.str_repeat('a', 101), 'q'],
            'perPage quá lớn' => ['perPage=1000', 'perPage'],
            'category là mảng' => ['category[]=ao', 'category'],
            'brand là mảng' => ['brand[]=sen', 'brand'],
            'shop quá 255 ký tự' => ['shop='.str_repeat('a', 256), 'shop'],
        ];
    }

    #[DataProvider('invalidQueries')]
    public function test_invalid_query_returns_422_in_laravel_validation_format(string $query, string $field): void
    {
        $this->api("products?$query")->assertUnprocessable()
            ->assertJsonStructure(['message', 'errors' => [$field]])
            ->assertJsonValidationErrors($field)
            ->assertJsonMissingPath('data');
    }

    public function test_unsupported_page_size_parameters_are_ignored(): void
    {
        foreach (range(1, 3) as $i) {
            $this->product($this->shop, "sp-$i");
        }

        // Không có tham số per_page/limit/order: giá trị lạ bị bỏ qua, giữ mặc định mới nhất trước và 24/trang.
        $response = $this->api('products?per_page=1&limit=1&order=asc')->assertOk()
            ->assertJsonPath('data.pagination.perPage', 24);
        $this->assertSame(['sp-3', 'sp-2', 'sp-1'], $this->slugs($response));
    }

    public function test_empty_filter_values_are_treated_as_no_filter(): void
    {
        $this->product($this->shop, 'sp');

        $this->assertSame(['sp'], $this->slugs($this->api('products?category=&brand=&shop=&featured=')));
    }

    /** @return array<string, array{0: string, 1: string}> */
    public static function unknownFilters(): array
    {
        return [
            'danh mục' => ['category', 'Không tìm thấy danh mục.'],
            'thương hiệu' => ['brand', 'Không tìm thấy thương hiệu.'],
            'cửa hàng' => ['shop', 'Không tìm thấy cửa hàng.'],
        ];
    }

    #[DataProvider('unknownFilters')]
    public function test_unknown_filter_slug_returns_json_404(string $filter, string $message): void
    {
        $this->api("products?$filter=khong-ton-tai")->assertNotFound()
            ->assertHeader('Content-Type', 'application/json')
            ->assertExactJson(['message' => $message]);
    }

    #[DataProvider('unknownFilters')]
    public function test_filters_accept_id_as_well_as_slug(string $filter, string $message): void
    {
        // SCRUM-75: category, brand, shop nhận slug hoặc id.
        $ids = [
            'category' => $this->category('ao'),
            'brand' => $this->brand('sen'),
            'shop' => $this->shop->id,
        ];
        $this->product($this->shop, 'sp', ['category_id' => $ids['category'], 'brand_id' => $ids['brand']]);

        $this->assertSame(['sp'], $this->slugs($this->api("products?$filter={$ids[$filter]}")));
        $this->api("products?$filter=khong-phai-uuid")->assertNotFound()->assertExactJson(['message' => $message]);
    }

    public function test_hidden_category_brand_and_shop_slugs_respond_exactly_like_missing_ones(): void
    {
        $this->category('danh-muc-an', status: 'INACTIVE');
        $this->brand('brand-an', 'INACTIVE');
        Shop::factory()->create(['slug' => 'shop-cho-duyet']);

        foreach (['category' => 'danh-muc-an', 'brand' => 'brand-an', 'shop' => 'shop-cho-duyet'] as $filter => $slug) {
            $hidden = $this->api("products?$filter=$slug");
            $missing = $this->api("products?$filter=khong-co");
            $hidden->assertNotFound();
            $this->assertSame($missing->json(), $hidden->json(), $filter);
        }
    }

    // Nhóm F: trường hợp biên

    public function test_empty_database_returns_an_empty_product_page(): void
    {
        $this->api('products')->assertOk()->assertExactJson([
            'success' => true,
            'message' => 'Lấy danh sách sản phẩm thành công.',
            'data' => ['items' => [], 'pagination' => ['page' => 1, 'perPage' => 24, 'total' => 0, 'lastPage' => 1]],
        ]);
    }

    public function test_pagination_last_page_beyond_last_page_and_total_count_only_visible_products(): void
    {
        foreach (range(1, 5) as $i) {
            $this->product($this->shop, "sp-$i");
        }
        $this->product($this->shop, 'nhap', ['status' => 'DRAFT']);
        $this->product($this->shop, 'khong-gia', variants: [['price' => 0]]);

        $this->api('products?perPage=2&page=3')->assertOk()
            ->assertJsonPath('data.pagination', ['page' => 3, 'perPage' => 2, 'total' => 5, 'lastPage' => 3])
            ->assertJsonCount(1, 'data.items')->assertJsonPath('data.items.0.slug', 'sp-1');
        $this->api('products?perPage=2&page=4')->assertOk()
            ->assertJsonPath('data.items', [])
            ->assertJsonPath('data.pagination', ['page' => 4, 'perPage' => 2, 'total' => 5, 'lastPage' => 3]);
        // page/perPage rỗng dùng giá trị mặc định.
        $this->api('products?page=&perPage=')->assertOk()->assertJsonPath('data.pagination.perPage', 24)->assertJsonCount(5, 'data.items');

        $seen = [];
        foreach (range(1, 3) as $page) {
            $seen = [...$seen, ...$this->slugs($this->api("products?perPage=2&page=$page"))];
        }
        $this->assertSame(['sp-5', 'sp-4', 'sp-3', 'sp-2', 'sp-1'], $seen);
    }

    public function test_products_created_at_the_same_time_are_ordered_by_id_across_pages(): void
    {
        $time = now();
        $ids = [];
        foreach (range(1, 4) as $i) {
            $ids[$this->product($this->shop, "cung-luc-$i", ['created_at' => $time])] = "cung-luc-$i";
        }
        ksort($ids, SORT_STRING);

        $pages = [...$this->slugs($this->api('products?perPage=2&page=1')), ...$this->slugs($this->api('products?perPage=2&page=2'))];
        $this->assertSame(array_values($ids), $pages);
    }

    public function test_product_without_media_category_brand_tags_or_inventory_uses_null_and_defaults(): void
    {
        $this->product($this->shop, 'tran-trui', ['thumbnail_url' => null]);

        $this->api('products')->assertOk()
            ->assertJsonPath('data.items.0.thumbnailUrl', null)
            ->assertJsonPath('data.items.0.category', null)
            ->assertJsonPath('data.items.0.brand', null)
            ->assertJsonPath('data.items.0.tags', [])
            ->assertJsonPath('data.items.0.availableStock', 0)
            ->assertJsonPath('data.items.0.comparePrice', null)
            ->assertJsonPath('data.items.0.ratingAverage', '0.00')
            ->assertJsonPath('data.items.0.isFeatured', false);
    }

    public function test_product_without_any_variant_is_not_listed_and_does_not_break_the_list(): void
    {
        $this->product($this->shop, 'khong-bien-the', variants: []);
        $this->product($this->shop, 'co-bien-the');

        $this->assertSame(['co-bien-the'], $this->slugs($this->api('products')));
    }

    public function test_vietnamese_names_and_url_encoded_unicode_slug_are_supported(): void
    {
        $category = $this->category('áo-dài', name: 'Áo dài truyền thống');
        $this->product($this->shop, 'ao-dai-lua', ['name' => 'Áo dài lụa tơ tằm "Huế" & phụ kiện', 'category_id' => $category]);

        $this->api('products?category='.rawurlencode('áo-dài'))->assertOk()
            ->assertJsonPath('data.items.0.name', 'Áo dài lụa tơ tằm "Huế" & phụ kiện')
            ->assertJsonPath('data.items.0.category.name', 'Áo dài truyền thống');
        // Slug có dấu khác slug không dấu.
        $this->api('products?category=ao-dai')->assertNotFound();
    }

    public function test_special_characters_in_filters_are_treated_as_plain_text(): void
    {
        $this->product($this->shop, 'sp');

        foreach (["' OR '1'='1", '%', '_', 'shop-mo%', '../shop-mo'] as $value) {
            $this->api('products?shop='.rawurlencode($value))->assertNotFound();
        }
        $this->assertSame(1, DB::table('products')->count());
    }

    public function test_product_list_query_count_does_not_grow_with_number_of_products(): void
    {
        $brand = $this->brand('sen');
        $category = $this->category('ao');
        $tag = $this->insertRow('product_tags', ['name' => 'Hot', 'slug' => 'hot', 'status' => 'ACTIVE']);
        $make = function (int $from, int $to) use ($brand, $category, $tag) {
            foreach (range($from, $to) as $i) {
                $shop = $this->openShop();
                $product = $this->product($shop, "sp-$i", ['brand_id' => $brand, 'category_id' => $category]);
                $this->insertRow('product_tag_mappings', ['product_id' => $product, 'tag_id' => $tag]);
            }
        };

        $make(1, 2);
        $few = $this->countQueries('products');
        $make(3, 20);

        $this->assertSame($few, $this->countQueries('products'));
        $this->assertLessThanOrEqual(15, $few);
    }
}
