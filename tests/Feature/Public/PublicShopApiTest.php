<?php

namespace Tests\Feature\Public;

use App\Enums\ShopStatus;
use App\Models\Shop;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Feature\Public\Concerns\BuildsPublicCatalog;
use Tests\TestCase;

/**
 * GET /api/public/shops và /api/public/shops/{slug}: cửa hàng công khai (SCRUM-73).
 */
class PublicShopApiTest extends TestCase
{
    use BuildsPublicCatalog;
    use RefreshDatabase;

    private const SHOP_FIELDS = ['id', 'name', 'slug', 'logoUrl', 'bannerUrl', 'addressProvince', 'ratingAverage', 'ratingCount', 'followersCount'];

    // Nhóm A: luồng thành công

    public function test_approved_shops_are_listed_by_name_with_pagination(): void
    {
        $this->openShop(['shop_name' => 'Bình An', 'slug' => 'binh-an']);
        $this->openShop(['shop_name' => 'An Khang', 'slug' => 'an-khang']);

        $this->api('shops')->assertOk()
            ->assertJsonPath('success', true)->assertJsonPath('message', 'Lấy danh sách cửa hàng thành công.')
            ->assertJsonStructure(['data' => ['items' => ['*' => self::SHOP_FIELDS], 'pagination' => ['page', 'perPage', 'total', 'lastPage']]])
            ->assertJsonPath('data.items.0.slug', 'an-khang')
            ->assertJsonPath('data.items.1.slug', 'binh-an')
            ->assertJsonPath('data.pagination', ['page' => 1, 'perPage' => 24, 'total' => 2, 'lastPage' => 1]);
    }

    public function test_shop_detail_returns_public_fields_and_counts_only_public_products(): void
    {
        $shop = $this->openShop(['shop_name' => 'Cửa hàng Ánh Dương', 'slug' => 'anh-duong', 'address_province' => 'Đà Nẵng']);
        $this->product($shop, 'ban-duoc');
        $this->product($shop, 'cho-duyet', ['status' => 'PENDING']);
        $this->product($shop, 'bien-the-an', variants: [['price' => 100, 'status' => 'INACTIVE']]);

        $response = $this->api('shops/anh-duong')->assertOk()
            ->assertJsonPath('message', 'Lấy thông tin cửa hàng thành công.')
            ->assertJsonPath('data.id', $shop->id)
            ->assertJsonPath('data.name', 'Cửa hàng Ánh Dương')
            ->assertJsonPath('data.addressProvince', 'Đà Nẵng')
            ->assertJsonPath('data.productCount', 1);
        $this->assertSame([...self::SHOP_FIELDS, 'productCount'], array_keys($response->json('data')));
    }

    // Nhóm B: quy tắc hiển thị

    /** @return array<string, array{0: ShopStatus|string}> */
    public static function hiddenShops(): array
    {
        return [
            'chờ duyệt' => [ShopStatus::Pending],
            'bị từ chối' => [ShopStatus::Rejected],
            'tạm dừng bán' => [ShopStatus::Paused],
            'bị khóa' => [ShopStatus::Suspended],
            'đã đóng' => [ShopStatus::Closed],
            'chủ shop bị khóa' => [User::STATUS_BANNED],
            'chủ shop bị đình chỉ' => [User::STATUS_SUSPENDED],
        ];
    }

    #[DataProvider('hiddenShops')]
    public function test_unapproved_shop_and_its_products_are_hidden_from_every_public_list(ShopStatus|string $case): void
    {
        $visible = $this->openShop(['slug' => 'shop-mo']);
        $this->product($visible, 'sp-mo');
        $hidden = $this->openShop(['slug' => 'shop-an']);
        $category = $this->category('ao');
        $brand = $this->brand('sen');
        $this->product($hidden, 'sp-an', ['category_id' => $category, 'brand_id' => $brand, 'is_featured' => true]);
        if ($case instanceof ShopStatus) {
            $hidden->update(['status' => $case]);
        } else {
            $hidden->owner->lock($case);
        }

        $this->assertSame(['shop-mo'], $this->slugs($this->api('shops')));
        $home = $this->api('home')->assertOk();
        $this->assertSame(['shop-mo'], $this->slugs($home, 'data.shops'));
        $this->assertSame([], $this->slugs($home, 'data.featuredProducts'));
        $this->assertSame(['sp-mo'], $this->slugs($home, 'data.newProducts'));
        foreach (['products', 'products?category=ao', 'products?brand=sen', 'products?featured=1'] as $uri) {
            $this->assertNotContains('sp-an', $this->slugs($this->api($uri)), $uri);
        }
        $this->api('shops/shop-an')->assertNotFound()->assertExactJson(['message' => 'Không tìm thấy cửa hàng.']);
        $this->api('products?shop=shop-an')->assertNotFound()->assertExactJson(['message' => 'Không tìm thấy cửa hàng.']);
    }

    // Nhóm C: luồng lỗi

    public function test_unknown_shop_slug_returns_json_404(): void
    {
        $this->api('shops/khong-ton-tai')->assertNotFound()
            ->assertHeader('Content-Type', 'application/json')
            ->assertExactJson(['message' => 'Không tìm thấy cửa hàng.']);
    }

    public function test_shop_id_cannot_be_used_in_place_of_slug(): void
    {
        $shop = $this->openShop(['slug' => 'shop-mo']);

        // Route tra theo slug; truyền UUID (đúng hay sai định dạng) đều là 404, không phải 422.
        foreach ([$shop->id, 'khong-phai-uuid', '123', str_repeat('a', 300)] as $slug) {
            $this->api("shops/$slug")->assertNotFound()->assertJsonPath('message', 'Không tìm thấy cửa hàng.');
        }
    }

    public function test_pending_shop_detail_is_404_and_looks_identical_to_a_missing_shop(): void
    {
        Shop::factory()->create(['slug' => 'dang-cho']);

        $pending = $this->api('shops/dang-cho');
        $missing = $this->api('shops/khong-co');

        $pending->assertNotFound();
        $this->assertSame($missing->status(), $pending->status());
        $this->assertSame($missing->json(), $pending->json());
    }

    /** @return array<string, array{0: string}> */
    public static function invalidPaging(): array
    {
        return [
            'page âm' => ['page=-1'],
            'page bằng 0' => ['page=0'],
            'page không phải số' => ['page=abc'],
            'page số thực' => ['page=1.5'],
            'page mảng' => ['page[]=1'],
            'perPage âm' => ['perPage=-3'],
            'perPage bằng 0' => ['perPage=0'],
            'perPage vượt 48' => ['perPage=49'],
            'perPage không phải số' => ['perPage=nhieu'],
        ];
    }

    #[DataProvider('invalidPaging')]
    public function test_invalid_paging_on_shop_list_returns_422_with_field_errors(string $query): void
    {
        $field = str_starts_with($query, 'page') ? 'page' : 'perPage';

        $this->api("shops?$query")->assertUnprocessable()
            ->assertJsonStructure(['message', 'errors' => [$field]])
            ->assertJsonValidationErrors($field);
    }

    // Nhóm F: trường hợp biên

    public function test_shop_pagination_beyond_last_page_returns_empty_items(): void
    {
        foreach (range(1, 3) as $i) {
            $this->openShop(['shop_name' => "Shop $i", 'slug' => "shop-$i"]);
        }
        Shop::factory()->create(['shop_name' => 'Shop 0 chờ']);

        $this->api('shops?perPage=2&page=2')->assertOk()
            ->assertJsonPath('data.pagination', ['page' => 2, 'perPage' => 2, 'total' => 3, 'lastPage' => 2])
            ->assertJsonPath('data.items.0.slug', 'shop-3');
        $this->api('shops?perPage=2&page=50')->assertOk()
            ->assertJsonPath('data.items', [])
            ->assertJsonPath('data.pagination', ['page' => 50, 'perPage' => 2, 'total' => 3, 'lastPage' => 2]);
    }

    public function test_shop_without_logo_or_banner_returns_nulls(): void
    {
        $this->openShop(['slug' => 'trong', 'logo_url' => null, 'banner_url' => null]);

        $this->api('shops/trong')->assertOk()
            ->assertJsonPath('data.logoUrl', null)->assertJsonPath('data.bannerUrl', null)
            ->assertJsonPath('data.productCount', 0)->assertJsonPath('data.ratingAverage', '0.00');
    }

    public function test_shop_slug_with_url_encoded_special_characters_is_404_not_500(): void
    {
        $this->openShop(['slug' => 'shop-mo']);

        foreach (['%27%20OR%201%3D1--', 'c%E1%BB%ADa-h%C3%A0ng', '..%2F..%2Fetc', 'shop-mo%00'] as $slug) {
            $this->api("shops/$slug")->assertNotFound();
        }
    }

    public function test_empty_database_returns_an_empty_shop_page(): void
    {
        $this->api('shops')->assertOk()
            ->assertJsonPath('data.items', [])
            ->assertJsonPath('data.pagination', ['page' => 1, 'perPage' => 24, 'total' => 0, 'lastPage' => 1]);
    }

    public function test_shop_list_query_count_does_not_grow_with_number_of_shops(): void
    {
        $this->openShop();
        $few = $this->countQueries('shops');
        foreach (range(1, 15) as $ignored) {
            $this->openShop();
        }

        $this->assertSame($few, $this->countQueries('shops'));
    }
}
