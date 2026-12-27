<?php

namespace Tests\Feature\RecentlyViewed;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Feature\Cart\Concerns\BuildsCart;
use Tests\TestCase;

/**
 * Trang và API danh sách "Sản phẩm đã xem" (SCRUM-88): tìm kiếm, sắp xếp, thông tin biến thể để thêm
 * vào giỏ, route trang /recently-viewed và phạm vi dữ liệu theo từng user.
 */
class RecentlyViewedListingTest extends TestCase
{
    use BuildsCart, RefreshDatabase;

    /** @var array<string, string> slug => id */
    private array $products = [];

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();
        $shop = $this->openShop();
        // slug => giá các biến thể đang bán; xem lần lượt theo thứ tự này, cách nhau một phút.
        $rows = [
            'iphone-16' => ['400000'],
            'noi-chien-dien' => ['599000'],
            'ao-thun' => ['150000', '180000'],
            'noi-com-dien' => ['1000000'],
        ];
        $this->user = $this->customer();
        foreach ($rows as $slug => $prices) {
            $id = $this->product($shop, $slug, [], array_map(fn (string $price) => ['price' => $price], $prices));
            $this->products[$slug] = $id;
            $this->travel(1)->minutes();
            $this->actingAs($this->user)->postJson('/api/customer/recently-viewed', ['productId' => $id])->assertNoContent();
        }
    }

    public function test_the_default_list_is_most_recent_first_with_variant_info(): void
    {
        $response = $this->list()->assertOk()
            ->assertJsonPath('data.*.slug', ['noi-com-dien', 'ao-thun', 'noi-chien-dien', 'iphone-16']);

        $single = DB::table('product_variants')->where('product_id', $this->products['iphone-16'])->value('id');
        $response->assertJsonPath('data.3.variantsCount', 1)
            ->assertJsonPath('data.3.defaultVariantId', $single)
            ->assertJsonPath('data.1.variantsCount', 2)
            ->assertJsonPath('data.1.defaultVariantId', null)
            ->assertJsonPath('data.1.priceMax', '180000.00');
    }

    public function test_inactive_variants_do_not_count_toward_the_variant_info(): void
    {
        DB::table('product_variants')->where('product_id', $this->products['ao-thun'])->where('price', '180000')
            ->update(['status' => 'INACTIVE']);
        $kept = DB::table('product_variants')->where('product_id', $this->products['ao-thun'])->where('status', 'ACTIVE')->value('id');

        $this->list()->assertOk()
            ->assertJsonPath('data.1.slug', 'ao-thun')
            ->assertJsonPath('data.1.variantsCount', 1)
            ->assertJsonPath('data.1.defaultVariantId', $kept)
            ->assertJsonPath('data.1.priceMax', null);
    }

    /** @return array<string, array{0: string, 1: list<string>}> */
    public static function sorts(): array
    {
        return [
            'viewed desc' => ['viewed_desc', ['noi-com-dien', 'ao-thun', 'noi-chien-dien', 'iphone-16']],
            'viewed asc' => ['viewed_asc', ['iphone-16', 'noi-chien-dien', 'ao-thun', 'noi-com-dien']],
            'price asc' => ['price_asc', ['ao-thun', 'iphone-16', 'noi-chien-dien', 'noi-com-dien']],
            'price desc' => ['price_desc', ['noi-com-dien', 'noi-chien-dien', 'iphone-16', 'ao-thun']],
        ];
    }

    /** @param list<string> $expected */
    #[DataProvider('sorts')]
    public function test_sorting(string $sort, array $expected): void
    {
        $this->list(['sort' => $sort])->assertOk()->assertJsonPath('data.*.slug', $expected);
    }

    public function test_equal_prices_keep_the_most_recent_view_first(): void
    {
        DB::table('product_variants')->where('product_id', $this->products['noi-chien-dien'])->update(['price' => '400000']);

        $this->list(['sort' => 'price_asc'])->assertOk()
            ->assertJsonPath('data.*.slug', ['ao-thun', 'noi-chien-dien', 'iphone-16', 'noi-com-dien']);
    }

    public function test_search_matches_every_term_in_the_name_and_keeps_the_limit(): void
    {
        $this->list(['q' => 'NOI  dien'])->assertOk()->assertJsonPath('data.*.slug', ['noi-com-dien', 'noi-chien-dien']);
        $this->list(['q' => 'noi', 'sort' => 'price_asc', 'limit' => 1])->assertOk()->assertJsonPath('data.*.slug', ['noi-chien-dien']);
        $this->list(['q' => '100%'])->assertOk()->assertJsonPath('data', []);
        $this->list(['q' => '   '])->assertOk()->assertJsonCount(4, 'data');
    }

    /** @return array<string, array{0: array<string, mixed>, 1: string}> */
    public static function invalidParameters(): array
    {
        return [
            'unknown sort' => [['sort' => 'rating_desc'], 'sort'],
            'query too long' => [['q' => str_repeat('a', 101)], 'q'],
            'limit too large' => [['limit' => 51], 'limit'],
        ];
    }

    /** @param array<string, mixed> $query */
    #[DataProvider('invalidParameters')]
    public function test_parameters_are_validated(array $query, string $field): void
    {
        $this->list($query)->assertUnprocessable()->assertJsonValidationErrors($field);
    }

    public function test_each_user_only_sees_and_changes_their_own_history(): void
    {
        $other = $this->customer();
        $this->actingAs($other)->postJson('/api/customer/recently-viewed', ['productId' => $this->products['ao-thun']])
            ->assertNoContent();

        $this->actingAs($other)->getJson('/api/customer/recently-viewed?q=noi')->assertOk()->assertJsonPath('data', []);
        // $other xóa một mục và xóa toàn bộ: lịch sử của user đầu không đổi.
        $this->deleteJson("/api/customer/recently-viewed/{$this->products['iphone-16']}")->assertNoContent();
        $this->deleteJson('/api/customer/recently-viewed')->assertNoContent();

        $this->list()->assertOk()->assertJsonCount(4, 'data');
        $this->assertDatabaseMissing('recentlyviewedproduct', ['user_id' => $other->id]);
    }

    public function test_the_page_needs_a_signed_in_customer_and_shares_the_unfiltered_total(): void
    {
        auth()->logout();
        $this->get('/recently-viewed')->assertRedirect(route('login'));
        $this->actingAs(User::factory()->create())->get('/recently-viewed')->assertForbidden();

        DB::table('products')->where('id', $this->products['iphone-16'])->update(['status' => 'INACTIVE']);
        $this->withoutVite();
        $this->actingAs($this->user)->get('/recently-viewed?q=noi')->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page->component('storefront/recently-viewed', false)
                ->where('total', 3));
    }

    /** @param array<string, mixed> $query */
    private function list(array $query = []): TestResponse
    {
        return $this->actingAs($this->user)->getJson('/api/customer/recently-viewed?'.http_build_query($query));
    }
}
