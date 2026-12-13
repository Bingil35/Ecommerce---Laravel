<?php

namespace Tests\Feature\Public;

use App\Enums\ShopStatus;
use App\Models\Shop;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Feature\Public\Concerns\BuildsPublicCatalog;
use Tests\TestCase;

/**
 * GET /api/public/shop-locations (SCRUM-77): bổ sung cho
 * PublicProductSearchApiTest::test_shop_locations_count_open_shops_and_public_products_per_trimmed_province.
 */
class PublicShopLocationsApiTest extends TestCase
{
    use BuildsPublicCatalog;
    use RefreshDatabase;

    public function test_province_whose_only_shops_are_hidden_is_not_listed(): void
    {
        $this->openShop(['address_province' => 'Hà Nội']);
        Shop::factory()->create(['address_province' => 'Đà Nẵng']);
        Shop::factory()->rejected()->create(['address_province' => 'Huế']);
        Shop::factory()->closed()->create(['address_province' => 'Cần Thơ']);
        $this->openShop(['address_province' => 'Hải Phòng', 'status' => ShopStatus::Paused]);
        $this->openShop(['address_province' => 'Nghệ An', 'status' => ShopStatus::Suspended]);
        $this->openShop(['address_province' => 'Quảng Ninh'])->owner->lock(User::STATUS_BANNED);

        $this->api('shop-locations')->assertOk()
            ->assertExactJson(['success' => true, 'message' => 'Lấy danh sách tỉnh/thành của cửa hàng thành công.',
                'data' => [['province' => 'Hà Nội', 'shopCount' => 1, 'productCount' => 0]]]);
    }

    public function test_product_count_skips_every_hidden_product_and_equals_the_product_search_total(): void
    {
        $shop = $this->openShop(['address_province' => 'Hà Nội']);
        $locked = $this->openShop(['address_province' => 'Hà Nội']);
        $hidden = $this->category('an', status: 'INACTIVE');
        $underHidden = $this->category('con', $hidden);
        $brand = $this->brand('an', 'INACTIVE');
        foreach (range(1, 3) as $i) {
            $this->product($shop, "hien-$i", variants: [['price' => 10], ['price' => 20]]);
        }
        $this->product($shop, 'nhap', ['status' => 'DRAFT']);
        $this->product($shop, 'cho', ['status' => 'PENDING']);
        $this->product($shop, 'danh-muc-an', ['category_id' => $hidden]);
        $this->product($shop, 'cha-an', ['category_id' => $underHidden]);
        $this->product($shop, 'thuong-hieu-an', ['brand_id' => $brand]);
        $this->product($shop, 'ngung-ban', variants: [['price' => 10, 'status' => 'INACTIVE']]);
        $this->product($shop, 'khong-bien-the', variants: []);
        $this->product($locked, 'shop-chu-bi-khoa');
        $locked->owner->lock(User::STATUS_BANNED);

        $this->api('shop-locations')->assertOk()
            ->assertJsonPath('data', [['province' => 'Hà Nội', 'shopCount' => 1, 'productCount' => 3]]);
        $this->api('products?shopProvince='.rawurlencode('Hà Nội'))->assertJsonPath('data.pagination.total', 3);
    }

    public function test_provinces_are_sorted_alphabetically_and_each_entry_has_only_public_fields(): void
    {
        foreach (['TP Hồ Chí Minh', 'An Giang', 'Hà Nội', 'Bắc Ninh', 'Cần Thơ', 'Bến Tre'] as $province) {
            $this->openShop(['address_province' => $province, 'phone' => '0900111222', 'address_detail' => 'Số 1 Bí Mật']);
        }

        $data = $this->api('shop-locations')->assertOk()->json('data');

        $this->assertSame(['An Giang', 'Bắc Ninh', 'Bến Tre', 'Cần Thơ', 'Hà Nội', 'TP Hồ Chí Minh'], array_column($data, 'province'));
        foreach ($data as $entry) {
            $this->assertSame(['province', 'shopCount', 'productCount'], array_keys($entry));
        }
        $json = json_encode($data, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
        $this->assertStringNotContainsString('0900111222', $json);
        $this->assertStringNotContainsString('Bí Mật', $json);
    }

    public function test_empty_database_returns_an_empty_list(): void
    {
        $this->api('shop-locations')->assertOk()->assertExactJson([
            'success' => true, 'message' => 'Lấy danh sách tỉnh/thành của cửa hàng thành công.', 'data' => [],
        ]);
    }

    public function test_guest_and_signed_in_users_get_the_same_locations(): void
    {
        $this->product($this->openShop(['address_province' => 'Hà Nội']), 'sp');
        $guest = $this->api('shop-locations')->assertOk()->json();
        $user = User::factory()->create();
        $user->assignRole('ADMIN');

        $this->assertSame($guest, $this->actingAs($user)->api('shop-locations')->assertOk()->json());
    }

    public function test_query_count_does_not_grow_with_number_of_shops_and_products(): void
    {
        $make = function (int $from, int $to) {
            foreach (range($from, $to) as $i) {
                $this->product($this->openShop(['address_province' => "Tỉnh $i"]), "sp-$i");
            }
        };

        $make(1, 2);
        $few = $this->countQueries('shop-locations');
        $make(3, 25);

        $this->assertSame($few, $this->countQueries('shop-locations'));
        $this->assertCount(25, $this->api('shop-locations')->json('data'));
    }

    /**
     * Không phân biệt hoa thường và xếp "Đ" theo bảng chữ tiếng Việt là việc của collation MySQL (utf8mb4_unicode_ci).
     * SQLite in-memory so sánh nhị phân nên test này chỉ chạy khi bộ test dùng MySQL.
     */
    public function test_province_matching_and_sorting_follow_the_mysql_collation(): void
    {
        if (DB::getDriverName() !== 'mysql') {
            $this->markTestSkipped('Cần MySQL: SQLite so sánh chuỗi nhị phân (phân biệt hoa thường, "Đ" xếp sau "Z").');
        }
        $this->product($this->openShop(['address_province' => 'Hà Nội']), 'hn');
        $this->product($this->openShop(['address_province' => 'Đà Nẵng']), 'dn');
        $this->openShop(['address_province' => 'Yên Bái']);

        $this->assertSame(['hn'], $this->slugs($this->api('products?shopProvince='.rawurlencode('HÀ NỘI'))));
        $this->assertSame(['Đà Nẵng', 'Hà Nội', 'Yên Bái'], array_column($this->api('shop-locations')->json('data'), 'province'));
    }
}
