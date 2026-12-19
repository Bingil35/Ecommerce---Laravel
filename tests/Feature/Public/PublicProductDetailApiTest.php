<?php

namespace Tests\Feature\Public;

use App\Models\Shop;
use App\Models\User;
use App\Services\Storefront\ProductDetail;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Feature\Public\Concerns\BuildsPublicCatalog;
use Tests\TestCase;

/**
 * Chi tiết sản phẩm và sản phẩm liên quan công khai (SCRUM-79, SCRUM-81):
 * /api/public/products/{slug} và /api/public/products/{slug}/related.
 */
class PublicProductDetailApiTest extends TestCase
{
    use BuildsPublicCatalog;
    use RefreshDatabase;

    private Shop $shop;

    private string $category;

    protected function setUp(): void
    {
        parent::setUp();
        $this->shop = $this->openShop(['shop_name' => 'Shop Mở', 'slug' => 'shop-mo', 'address_province' => 'Hà Nội']);
        $this->category = $this->category('dien-thoai', $this->category('dien-tu', name: 'Điện tử'), name: 'Điện thoại');
    }

    private function detail(string $slug): TestResponse
    {
        return $this->getJson("/api/public/products/$slug");
    }

    /**
     * Thêm thuộc tính và gắn giá trị cho từng biến thể (theo thứ tự sku), như ProductVariants::sync tạo ra.
     *
     * @param  array<string, list<string>>  $options  tên thuộc tính => giá trị theo thứ tự hiển thị
     * @param  list<list<string>>  $selections  giá trị của từng biến thể, theo thứ tự thuộc tính
     */
    private function attachOptions(string $product, array $options, array $selections): void
    {
        $ids = [];
        $position = 0;
        foreach ($options as $name => $values) {
            $option = $this->insertRow('product_options', ['product_id' => $product, 'name' => $name, 'sort_order' => $position]);
            foreach ($values as $sort => $value) {
                $ids[$position][$value] = $this->insertRow('product_option_values', [
                    'product_option_id' => $option, 'value' => $value, 'sort_order' => $sort,
                ]);
            }
            $position++;
        }
        $variants = DB::table('product_variants')->where('product_id', $product)->orderBy('sku')->pluck('id');
        foreach ($selections as $i => $values) {
            foreach ($values as $position => $value) {
                DB::table('variant_option_values')->insert(['variant_id' => $variants[$i], 'option_value_id' => $ids[$position][$value]]);
            }
        }
    }

    public function test_detail_returns_what_the_product_page_needs(): void
    {
        $brand = $this->brand('apple', name: 'Apple');
        $product = $this->product($this->shop, 'iphone', [
            'name' => 'iPhone 16', 'description' => "Dòng 1\nDòng 2", 'category_id' => $this->category, 'brand_id' => $brand,
            'is_featured' => true, 'rating_average' => 4.5, 'rating_count' => 12, 'thumbnail_url' => '/product-media/x',
        ], [
            ['price' => 20000000, 'compare_price' => 22000000],
            ['price' => 18000000],
            ['price' => 25000000],
        ]);
        $this->stock($product, [[10, 3], [2, 5], [7]]);
        $this->attachOptions($product, ['Màu' => ['Đen', 'Trắng'], 'Bộ nhớ' => ['128GB', '256GB']], [
            ['Đen', '128GB'], ['Trắng', '128GB'], ['Đen', '256GB'],
        ]);
        $this->tag($product, 'moi-ve');
        $this->tag($product, 'an-di', 'INACTIVE');
        $video = $this->insertRow('product_media', ['product_id' => $product, 'path' => 'p/v.mp4', 'media_type' => 'video', 'sort_order' => 0]);
        $cover = $this->insertRow('product_media', ['product_id' => $product, 'path' => 'p/c.png', 'media_type' => 'image', 'sort_order' => 1, 'is_cover' => true]);

        $data = $this->detail('iphone')->assertOk()->assertJsonPath('success', true)->json('data');

        $this->assertSame(['id' => $product, 'name' => 'iPhone 16', 'slug' => 'iphone', 'description' => "Dòng 1\nDòng 2"],
            array_intersect_key($data, array_flip(['id', 'name', 'slug', 'description'])));
        // Giá hiển thị là biến thể rẻ nhất; tồn chung là tổng tồn có thể bán của các biến thể (7 + 0 + 7).
        $this->assertSame(['18000000.00', null, '25000000.00', 14], [$data['price'], $data['comparePrice'], $data['priceMax'], $data['availableStock']]);
        $this->assertSame(['4.50', 12, true], [$data['ratingAverage'], $data['ratingCount'], $data['isFeatured']]);
        $this->assertSame(['dien-tu', 'dien-thoai'], array_column($data['categoryTrail'], 'slug'));
        $this->assertSame(['Apple', 'apple'], [$data['brand']['name'], $data['brand']['slug']]);
        $this->assertSame(['Shop Mở', 'shop-mo', 'Hà Nội'], [$data['shop']['name'], $data['shop']['slug'], $data['shop']['addressProvince']]);
        $this->assertSame(['moi-ve'], array_column($data['tags'], 'slug'));
        // Ảnh đại diện lên đầu; mọi media đi qua route có kiểm tra quyền xem.
        $this->assertSame([[$cover, 'image', "/product-media/$cover", true], [$video, 'video', "/product-media/$video", false]],
            array_map(fn (array $m) => [$m['id'], $m['type'], $m['url'], $m['isCover']], $data['media']));
        $this->assertSame([['name' => 'Màu', 'values' => ['Đen', 'Trắng']], ['name' => 'Bộ nhớ', 'values' => ['128GB', '256GB']]], $data['options']);
        $this->assertSame([
            ['iphone-1', '18000000.00', null, 0, ['Trắng', '128GB']],
            ['iphone-0', '20000000.00', '22000000.00', 7, ['Đen', '128GB']],
            ['iphone-2', '25000000.00', null, 7, ['Đen', '256GB']],
        ], array_map(fn (array $v) => [$v['sku'], $v['price'], $v['comparePrice'], $v['availableStock'], $v['values']], $data['variants']));
    }

    public function test_only_sellable_variants_and_the_option_values_they_use_are_returned(): void
    {
        $product = $this->product($this->shop, 'ao', ['category_id' => $this->category], [
            ['price' => 100], ['price' => 120, 'status' => 'INACTIVE'], ['price' => 0], ['price' => 130, 'status' => 'ARCHIVED', 'archive_key' => 'x'],
        ]);
        $this->attachOptions($product, ['Size' => ['S', 'M', 'L', 'XL']], [['S'], ['M'], ['L'], ['XL']]);

        $data = $this->detail('ao')->assertOk()->json('data');

        $this->assertSame(['ao-0'], array_column($data['variants'], 'sku'));
        $this->assertSame([['name' => 'Size', 'values' => ['S']]], $data['options']);
        // Chưa có dòng tồn kho thì coi như hết hàng.
        $this->assertSame(0, $data['availableStock']);
    }

    public function test_a_variant_image_must_belong_to_the_same_product(): void
    {
        $other = $this->product($this->shop, 'khac', ['category_id' => $this->category]);
        $foreign = $this->media($other);
        $product = $this->product($this->shop, 'ao', ['category_id' => $this->category], [['price' => 100], ['price' => 110]]);
        $own = $this->media($product);
        $variants = DB::table('product_variants')->where('product_id', $product)->orderBy('sku')->pluck('id');
        DB::table('product_variants')->where('id', $variants[0])->update(['primary_media_id' => $own]);
        DB::table('product_variants')->where('id', $variants[1])->update(['primary_media_id' => $foreign]);

        $this->assertSame([$own, null], array_column($this->detail('ao')->assertOk()->json('data.variants'), 'mediaId'));
    }

    /** @return array<string, array{0: callable(self, string): void}> */
    public static function notForSale(): array
    {
        $product = fn (array $changes) => fn (self $test, string $id) => DB::table('products')->where('id', $id)->update($changes);
        $shop = fn (array $changes) => fn (self $test) => $test->shop->forceFill($changes)->save();

        return [
            'bản nháp' => [$product(['status' => 'DRAFT'])],
            'chờ duyệt' => [$product(['status' => 'PENDING'])],
            'bị từ chối' => [$product(['status' => 'REJECTED'])],
            'ngừng bán' => [$product(['status' => 'INACTIVE'])],
            'shop chờ duyệt' => [$shop(['status' => 'PENDING'])],
            'shop tạm ngưng' => [$shop(['status' => 'PAUSED'])],
            'shop bị khóa' => [$shop(['status' => 'SUSPENDED'])],
            'shop đã đóng' => [$shop(['status' => 'CLOSED'])],
            'chủ shop bị khóa' => [fn (self $test) => User::query()->whereKey($test->shop->owner_user_id)->update(['status' => User::STATUS_SUSPENDED])],
            'danh mục tắt' => [fn (self $test) => DB::table('categories')->where('id', $test->category)->update(['status' => 'INACTIVE'])],
            'danh mục cha tắt' => [fn (self $test) => DB::table('categories')->where('slug', 'dien-tu')->update(['status' => 'INACTIVE'])],
            'thương hiệu tắt' => [fn (self $test, string $id) => DB::table('products')->where('id', $id)->update(['brand_id' => $test->brand('an', 'INACTIVE')])],
            'không còn biến thể bán được' => [fn (self $test, string $id) => DB::table('product_variants')->where('product_id', $id)->update(['status' => 'INACTIVE'])],
        ];
    }

    #[DataProvider('notForSale')]
    public function test_products_that_are_not_for_sale_are_not_found(callable $hide): void
    {
        $id = $this->product($this->shop, 'an', ['category_id' => $this->category]);
        $this->detail('an')->assertOk();

        $hide($this, $id);

        $this->detail('an')->assertNotFound()->assertExactJson(['message' => 'Không tìm thấy sản phẩm.']);
        $this->getJson('/api/public/products/an/related')->assertNotFound();
    }

    public function test_unknown_slugs_are_not_found(): void
    {
        $this->detail('khong-co')->assertNotFound()->assertExactJson(['message' => 'Không tìm thấy sản phẩm.']);
        $this->getJson('/api/public/products/khong-co/related')->assertNotFound();
    }

    public function test_an_archived_copy_with_the_same_slug_does_not_replace_the_live_product(): void
    {
        $archived = $this->product($this->shop, 'ao', ['status' => 'ARCHIVED', 'category_id' => $this->category]);
        DB::table('products')->where('id', $archived)->update(['archive_key' => $archived]);
        $live = $this->product($this->shop, 'ao-moi', ['category_id' => $this->category]);
        DB::table('products')->where('id', $live)->update(['slug' => 'ao']);

        $this->assertSame($live, $this->detail('ao')->assertOk()->json('data.id'));
    }

    public function test_related_products_share_the_category_and_are_for_sale(): void
    {
        $other = $this->category('may-tinh');
        $this->product($this->shop, 'goc', ['category_id' => $this->category]);
        $this->product($this->shop, 'cu', ['category_id' => $this->category]);
        $this->product($this->shop, 'noi-bat', ['category_id' => $this->category, 'is_featured' => true]);
        $this->product($this->shop, 'moi', ['category_id' => $this->category]);
        $this->product($this->shop, 'khac-muc', ['category_id' => $other]);
        $this->product($this->shop, 'chua-duyet', ['category_id' => $this->category, 'status' => 'PENDING']);
        $this->product(Shop::factory()->create(), 'shop-cho', ['category_id' => $this->category]);

        $response = $this->getJson('/api/public/products/goc/related')->assertOk();

        // Nổi bật trước, rồi mới nhất; không có chính nó, sản phẩm khác danh mục hay không được bán.
        $this->assertSame(['noi-bat', 'moi', 'cu'], $this->slugs($response, 'data'));
        $this->assertSame(['id', 'name', 'slug'], array_keys($response->json('data.0.shop')));
    }

    public function test_related_products_are_limited_and_empty_without_a_category(): void
    {
        foreach (range(1, ProductDetail::RELATED_LIMIT + 3) as $i) {
            $this->product($this->shop, "sp-$i", ['category_id' => $this->category]);
        }
        $this->product($this->shop, 'khong-muc');

        $this->assertCount(ProductDetail::RELATED_LIMIT, $this->getJson('/api/public/products/sp-1/related')->assertOk()->json('data'));
        $this->getJson('/api/public/products/khong-muc/related')->assertOk()->assertExactJson([
            'success' => true, 'message' => 'Lấy sản phẩm liên quan thành công.', 'data' => [],
        ]);
    }

    public function test_query_count_does_not_grow_with_variants_media_or_options(): void
    {
        $small = $this->product($this->shop, 'nho', ['category_id' => $this->category]);
        $this->attachOptions($small, ['Size' => ['S']], [['S']]);
        $variants = array_map(fn (int $i) => ['price' => 100 + $i], range(0, 7));
        $large = $this->product($this->shop, 'lon', ['category_id' => $this->category], $variants);
        $this->attachOptions($large, ['Màu' => ['Đỏ', 'Xanh'], 'Size' => ['S', 'M', 'L', 'XL']],
            array_map(fn (int $i) => [$i < 4 ? 'Đỏ' : 'Xanh', ['S', 'M', 'L', 'XL'][$i % 4]], range(0, 7)));
        $this->stock($large, array_fill(0, 8, [5]));
        foreach (range(0, 5) as $sort) {
            $this->media($large, $sort);
        }

        $this->assertSame($this->countQueries('products/nho'), $this->countQueries('products/lon'));
    }

    public function test_ids_in_the_url_are_not_treated_as_slugs(): void
    {
        $id = $this->product($this->shop, 'ao', ['category_id' => $this->category]);

        $this->detail($id)->assertNotFound();
    }
}
