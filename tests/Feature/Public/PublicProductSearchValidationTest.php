<?php

namespace Tests\Feature\Public;

use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Feature\Public\Concerns\BuildsPublicCatalog;
use Tests\TestCase;

/**
 * GET /api/public/products: các trường hợp 422 chưa có trong PublicProductApiTest::invalidQueries và
 * các giá trị sát ngưỡng vẫn hợp lệ (SCRUM-77). Tham số dùng camelCase như SearchProductsRequest.
 */
class PublicProductSearchValidationTest extends TestCase
{
    use BuildsPublicCatalog;
    use RefreshDatabase;

    /** @return array<string, array{0: string, 1: string}> */
    public static function invalidQueries(): array
    {
        return [
            'priceMin chữ' => ['priceMin=abc', 'priceMin'],
            'priceMax âm' => ['priceMax=-0.01', 'priceMax'],
            'priceMin vượt DECIMAL(18,2)' => ['priceMin=1e20', 'priceMin'],
            'priceMin là mảng' => ['priceMin[]=1', 'priceMin'],
            'ratingMin chữ' => ['ratingMin=cao', 'ratingMin'],
            'ratingMin là mảng' => ['ratingMin[]=4', 'ratingMin'],
            'page thập phân' => ['page=1.5', 'page'],
            'perPage thập phân' => ['perPage=2.5', 'perPage'],
            'page có ký tự lạ' => ['page=1abc', 'page'],
            'inStock là yes' => ['inStock=yes', 'inStock'],
            'inStock là mảng' => ['inStock[]=1', 'inStock'],
            'featured là 2' => ['featured=2', 'featured'],
            'q là mảng' => ['q[]=ao', 'q'],
            'shopProvince lồng mảng' => ['shopProvince[0][]=HN', 'shopProvince.0'],
            'quá nhiều shopProvince' => [implode('&', array_fill(0, 101, 'shopProvince[]=HN')), 'shopProvince'],
            'category là mảng' => ['category[]=ao', 'category'],
            'shop là mảng' => ['shop[]=shop-mo', 'shop'],
            'sort là mảng' => ['sort[]=newest', 'sort'],
            'sort viết hoa' => ['sort=PRICE_ASC', 'sort'],
            'sort có hậu tố SQL' => ['sort='.rawurlencode('newest, (select 1)'), 'sort'],
            'sort là tên cột' => ['sort=products.id', 'sort'],
            'q 101 ký tự có dấu' => ['q='.rawurlencode(str_repeat('ệ', 101)), 'q'],
        ];
    }

    #[DataProvider('invalidQueries')]
    public function test_invalid_query_returns_422_on_the_offending_field_only(string $query, string $field): void
    {
        // Gọi thẳng, không qua api(): api() tự thêm sort=newest và sẽ ghi đè sort[]=.
        $response = $this->getJson("/api/public/products?$query")->assertUnprocessable()
            ->assertJsonStructure(['message', 'errors' => [$field]])->assertJsonMissingPath('data');

        $this->assertSame([$field], array_keys($response->json('errors')));
    }

    public function test_price_range_error_is_reported_on_price_max_only(): void
    {
        $response = $this->api('products?priceMin=100.01&priceMax=100')->assertUnprocessable();

        $this->assertSame(['priceMax' => ['Giá tối đa phải lớn hơn hoặc bằng giá tối thiểu.']], $response->json('errors'));
    }

    public function test_range_check_is_skipped_when_one_bound_is_already_invalid(): void
    {
        // priceMin sai kiểu: chỉ báo priceMin, không thêm lỗi khoảng giá vào priceMax.
        $response = $this->api('products?priceMin=abc&priceMax=100')->assertUnprocessable();
        $this->assertSame(['priceMin'], array_keys($response->json('errors')));

        // priceMax đã lỗi (âm) thì không chồng thêm thông báo khoảng giá.
        $response = $this->api('products?priceMin=5&priceMax=-1')->assertUnprocessable();
        $this->assertCount(1, $response->json('errors.priceMax'));
    }

    public function test_several_invalid_parameters_are_reported_together(): void
    {
        $this->api('products?priceMin=-1&ratingMin=6&sort=x&perPage=0&inStock=maybe')->assertUnprocessable()
            ->assertJsonValidationErrors(['priceMin', 'ratingMin', 'sort', 'perPage', 'inStock']);
    }

    /** @return array<string, array{0: string}> */
    public static function validEdgeQueries(): array
    {
        return [
            'q đúng 100 ký tự có dấu' => ['q='.rawurlencode(str_repeat('ệ', 100))],
            'q dài hơn 100 nhưng chỉ do khoảng trắng hai đầu' => ['q='.rawurlencode(str_repeat(' ', 60).'ao'.str_repeat(' ', 60))],
            'shopProvince đúng 120 ký tự' => ['shopProvince='.rawurlencode(str_repeat('Đ', 120))],
            'nhiều shopProvince dạng mảng' => ['shopProvince[]=HN&shopProvince[]='.rawurlencode('Hà Nội, cũ')],
            'priceMin bằng priceMax' => ['priceMin=100&priceMax=100'],
            'giá 0' => ['priceMin=0&priceMax=0'],
            'giá lớn nhất' => ['priceMax=9999999999999999'],
            'ratingMin 0' => ['ratingMin=0'],
            'ratingMin 5' => ['ratingMin=5'],
            'ratingMin thập phân' => ['ratingMin=4.5'],
            'boolean dạng chữ' => ['inStock=false&featured=true'],
            'boolean dạng số' => ['inStock=0&featured=1'],
            'sort rỗng dùng mặc định' => ['sort='],
            'page rỗng dùng mặc định' => ['page=&perPage='],
            'tham số lạ bị bỏ qua' => ['foo=bar&order=desc'],
        ];
    }

    #[DataProvider('validEdgeQueries')]
    public function test_values_on_the_edge_of_each_rule_are_accepted(string $query): void
    {
        $this->product($this->openShop(), 'sp');

        $this->api("products?$query")->assertOk()->assertJsonPath('success', true)
            ->assertJsonStructure(['data' => ['items', 'pagination' => ['page', 'perPage', 'total', 'lastPage']]]);
    }
}
