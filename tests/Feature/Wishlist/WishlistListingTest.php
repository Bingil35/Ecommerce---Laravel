<?php

namespace Tests\Feature\Wishlist;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Feature\Cart\Concerns\BuildsCart;
use Tests\TestCase;

/**
 * Trang và API danh sách yêu thích (SCRUM-88): tìm kiếm, sắp xếp, lọc, tab danh mục, xóa tất cả,
 * route trang /wishlist và số trên icon tim ở header.
 */
class WishlistListingTest extends TestCase
{
    use BuildsCart, RefreshDatabase;

    /** @var array<string, string> slug => id */
    private array $products = [];

    private string $electronics;

    private string $home;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();
        $shop = $this->openShop();
        $this->electronics = $this->category('dien-tu', sort: 1, name: 'Điện tử');
        $this->home = $this->category('gia-dung', sort: 2, name: 'Gia dụng');
        // slug => [danh mục, giá, tồn, điểm, lượt đánh giá]
        $rows = [
            'iphone-16' => [$this->electronics, '400000', 100, 4.9, 203],
            'laptop-asus' => [$this->electronics, '600000', 0, 4.7, 98],
            'tu-lanh' => [$this->home, '1000000', 10, 0, 0],
            'noi-chien' => [$this->home, '599000', 30, 4.7, 120],
            'kem-chong-nang' => [null, '160000', 200, 4.6, 67],
        ];
        $this->user = $this->customer();
        foreach ($rows as $slug => [$category, $price, $stock, $rating, $count]) {
            $id = $this->product($shop, $slug, ['category_id' => $category, 'rating_average' => $rating, 'rating_count' => $count],
                [['price' => $price]]);
            $this->stock($id, [[$stock]]);
            $this->products[$slug] = $id;
            $this->travel(1)->minutes();
            $this->actingAs($this->user)->putJson("/api/customer/wishlist/items/$id")->assertCreated();
        }
    }

    public function test_the_default_list_is_newest_first_with_category_meta(): void
    {
        $this->list()->assertOk()
            ->assertJsonPath('data.items.*.slug', ['kem-chong-nang', 'noi-chien', 'tu-lanh', 'laptop-asus', 'iphone-16'])
            ->assertJsonPath('data.pagination.total', 5)
            ->assertJsonPath('data.meta.totalAll', 5)
            ->assertJsonPath('data.meta.categories', [
                ['id' => $this->electronics, 'name' => 'Điện tử', 'slug' => 'dien-tu', 'count' => 2],
                ['id' => $this->home, 'name' => 'Gia dụng', 'slug' => 'gia-dung', 'count' => 2],
            ]);
    }

    /** @return array<string, array{0: string, 1: list<string>}> */
    public static function sorts(): array
    {
        return [
            'newest' => ['newest', ['kem-chong-nang', 'noi-chien', 'tu-lanh', 'laptop-asus', 'iphone-16']],
            'oldest' => ['oldest', ['iphone-16', 'laptop-asus', 'tu-lanh', 'noi-chien', 'kem-chong-nang']],
            'price ascending' => ['price_asc', ['kem-chong-nang', 'iphone-16', 'noi-chien', 'laptop-asus', 'tu-lanh']],
            'price descending' => ['price_desc', ['tu-lanh', 'laptop-asus', 'noi-chien', 'iphone-16', 'kem-chong-nang']],
            // Cùng 4.7 thì nhiều lượt đánh giá hơn trước.
            'rating' => ['rating_desc', ['iphone-16', 'noi-chien', 'laptop-asus', 'kem-chong-nang', 'tu-lanh']],
        ];
    }

    /** @param list<string> $expected */
    #[DataProvider('sorts')]
    public function test_sorting(string $sort, array $expected): void
    {
        $this->list(['sort' => $sort])->assertOk()->assertJsonPath('data.items.*.slug', $expected);
    }

    public function test_filters_combine_and_keep_the_unfiltered_meta(): void
    {
        $this->list(['q' => 'NOI'])->assertOk()->assertJsonPath('data.items.*.slug', ['noi-chien']);
        $this->list(['categoryId' => strtoupper($this->electronics)])->assertOk()
            ->assertJsonPath('data.items.*.slug', ['laptop-asus', 'iphone-16']);
        $this->list(['priceFrom' => '400000', 'priceTo' => '600000', 'sort' => 'price_asc'])->assertOk()
            ->assertJsonPath('data.items.*.slug', ['iphone-16', 'noi-chien', 'laptop-asus']);
        $this->list(['inStock' => 'true', 'categoryId' => $this->electronics])->assertOk()
            ->assertJsonPath('data.items.*.slug', ['iphone-16'])
            ->assertJsonPath('data.pagination.total', 1)
            ->assertJsonPath('data.meta.totalAll', 5)
            ->assertJsonPath('data.meta.categories.0.count', 2);
        $this->list(['q' => 'khong-co'])->assertOk()->assertJsonPath('data.items', [])
            ->assertJsonPath('data.pagination.total', 0)->assertJsonPath('data.meta.totalAll', 5);
    }

    public function test_pagination_follows_the_filtered_total(): void
    {
        $this->list(['perPage' => 2, 'page' => 2, 'sort' => 'oldest'])->assertOk()
            ->assertJsonPath('data.items.*.slug', ['tu-lanh', 'noi-chien'])
            ->assertJsonPath('data.pagination', ['page' => 2, 'perPage' => 2, 'total' => 5, 'lastPage' => 3]);
    }

    public function test_hidden_products_are_left_out_of_counts_and_tabs(): void
    {
        DB::table('products')->where('id', $this->products['tu-lanh'])->update(['status' => 'INACTIVE']);

        $this->list()->assertOk()->assertJsonPath('data.meta.totalAll', 4)
            ->assertJsonPath('data.meta.categories.1.count', 1);
    }

    /** @return array<string, array{0: array<string, mixed>, 1: string}> */
    public static function invalidParameters(): array
    {
        return [
            'unknown sort' => [['sort' => 'name_asc'], 'sort'],
            'category not a uuid' => [['categoryId' => 'dien-tu'], 'categoryId'],
            'negative price' => [['priceFrom' => '-1'], 'priceFrom'],
            'price range reversed' => [['priceFrom' => '500', 'priceTo' => '100'], 'priceTo'],
            'in stock not a boolean' => [['inStock' => 'yes'], 'inStock'],
            'query too long' => [['q' => str_repeat('a', 101)], 'q'],
            'page size too large' => [['perPage' => 51], 'perPage'],
        ];
    }

    /** @param array<string, mixed> $query */
    #[DataProvider('invalidParameters')]
    public function test_parameters_are_validated(array $query, string $field): void
    {
        $this->list($query)->assertUnprocessable()->assertJsonValidationErrors($field);
    }

    public function test_clear_removes_only_the_signed_in_users_items(): void
    {
        $other = $this->customer();
        $this->actingAs($other)->putJson("/api/customer/wishlist/items/{$this->products['iphone-16']}")->assertCreated();

        $this->actingAs($this->user)->deleteJson('/api/customer/wishlist')->assertNoContent();
        $this->actingAs($this->user)->deleteJson('/api/customer/wishlist')->assertNoContent();

        $this->list()->assertOk()->assertJsonPath('data.meta.totalAll', 0);
        $this->actingAs($other)->getJson('/api/customer/wishlist')->assertOk()
            ->assertJsonPath('data.items.*.slug', ['iphone-16']);
        $this->deleteJson('/api/customer/wishlist')->assertNoContent(); // Vẫn đang đăng nhập là $other.
        $this->assertDatabaseCount('wishlistitems', 0);
    }

    public function test_the_page_needs_a_signed_in_customer(): void
    {
        auth()->logout();
        $this->get('/wishlist')->assertRedirect(route('login'));
        $this->actingAs(User::factory()->create())->get('/wishlist')->assertForbidden();
        $this->deleteJson('/api/customer/wishlist')->assertForbidden();

        $this->withoutVite();
        $this->actingAs($this->user)->get('/wishlist')->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page->component('storefront/wishlist', false)
                ->where('wishlistCount', 5));
    }

    public function test_the_header_count_is_shared_only_with_customers(): void
    {
        DB::table('products')->where('id', $this->products['tu-lanh'])->update(['status' => 'INACTIVE']);

        $this->actingAs($this->user)->get('/')->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page->where('wishlistCount', 4));
        $this->actingAs(User::factory()->create())->get('/')->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page->where('wishlistCount', null));
        $unverified = User::factory()->unverified()->create();
        $unverified->assignRole('CUSTOMER');
        $this->actingAs($unverified)->get('/')->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page->where('wishlistCount', null));
        auth()->logout();
        $this->get('/')->assertOk()->assertInertia(fn (AssertableInertia $page) => $page->where('wishlistCount', null));
    }

    /** @param array<string, mixed> $query */
    private function list(array $query = []): TestResponse
    {
        return $this->actingAs($this->user)->getJson('/api/customer/wishlist?'.http_build_query($query));
    }
}
