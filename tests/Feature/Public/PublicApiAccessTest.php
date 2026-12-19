<?php

namespace Tests\Feature\Public;

use App\Models\Shop;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Feature\Public\Concerns\BuildsPublicCatalog;
use Tests\TestCase;

/**
 * Quyền truy cập và phương thức HTTP của mọi endpoint /api/public/* (SCRUM-73, nhóm C và D).
 */
class PublicApiAccessTest extends TestCase
{
    use BuildsPublicCatalog;
    use RefreshDatabase;

    private Shop $openShop;

    private Shop $pendingShop;

    protected function setUp(): void
    {
        parent::setUp();
        $this->openShop = $this->openShop(['slug' => 'shop-mo']);
        $this->pendingShop = Shop::factory()->create(['slug' => 'shop-cho']);
        $category = $this->category('ao');
        $this->category('an', status: 'INACTIVE');
        $this->brand('sen');
        $this->banner('Hiện');
        $this->banner('Ẩn', status: 'INACTIVE');
        $this->product($this->openShop, 'sp-mo', ['category_id' => $category, 'is_featured' => true]);
        $this->product($this->openShop, 'sp-nhap', ['status' => 'PENDING', 'is_featured' => true]);
        $this->product($this->pendingShop, 'sp-shop-cho', ['category_id' => $category, 'is_featured' => true]);
    }

    /** @return array<string, array{0: string}> */
    public static function endpoints(): array
    {
        $uris = [...self::publicEndpoints(), 'shops/shop-mo', 'products?category=ao', 'products?shop=shop-mo', 'products/sp-mo', 'products/sp-mo/related'];

        return array_combine($uris, array_map(fn (string $uri) => [$uri], $uris));
    }

    // Nhóm D: quyền truy cập

    #[DataProvider('endpoints')]
    public function test_guest_can_call_every_public_endpoint(string $uri): void
    {
        $this->assertGuest();
        $this->api($uri)->assertOk()->assertJsonPath('success', true);
    }

    /** @return array<string, array{0: string}> */
    public static function roles(): array
    {
        return ['khách hàng' => ['CUSTOMER'], 'chủ shop' => ['SHOP_OWNER'], 'quản trị' => ['ADMIN']];
    }

    #[DataProvider('roles')]
    public function test_signed_in_user_sees_exactly_the_same_public_data_as_a_guest(string $role): void
    {
        $guest = [];
        foreach (array_keys(self::endpoints()) as $uri) {
            $guest[$uri] = $this->api($uri)->assertOk()->json();
        }
        $user = User::factory()->create();
        $user->assignRole($role);

        foreach ($guest as $uri => $expected) {
            $this->assertSame($expected, $this->actingAs($user)->api($uri)->assertOk()->json(), "$role: $uri");
        }
    }

    public function test_owner_of_a_pending_shop_does_not_see_their_own_shop_or_products_publicly(): void
    {
        $owner = $this->pendingShop->owner;
        $owner->assignRole('SHOP_OWNER');
        $this->actingAs($owner);

        $this->assertNotContains('shop-cho', $this->slugs($this->api('shops')));
        $this->assertNotContains('sp-shop-cho', $this->slugs($this->api('products')));
        $this->assertNotContains('sp-shop-cho', $this->slugs($this->api('products?category=ao')));
        $home = $this->api('home')->assertOk();
        $this->assertNotContains('shop-cho', $this->slugs($home, 'data.shops'));
        $this->assertNotContains('sp-shop-cho', $this->slugs($home, 'data.newProducts'));
        $this->api('shops/shop-cho')->assertNotFound();
        $this->api('products?shop=shop-cho')->assertNotFound();
    }

    public function test_owner_of_an_open_shop_does_not_see_their_own_pending_product_publicly(): void
    {
        $owner = $this->openShop->owner;
        $owner->assignRole('SHOP_OWNER');

        $this->assertSame(['sp-mo'], $this->slugs($this->actingAs($owner)->api('products?shop=shop-mo')));
        $this->actingAs($owner)->api('shops/shop-mo')->assertJsonPath('data.productCount', 1);
    }

    #[DataProvider('endpoints')]
    public function test_invalid_or_expired_credentials_do_not_turn_public_endpoints_into_401(string $uri): void
    {
        $this->api($uri, ['Authorization' => 'Bearer het-han-hoac-gia-mao'])->assertOk();
        $this->withUnencryptedCookie(config('session.cookie'), 'phien-khong-hop-le')
            ->withCookie('XSRF-TOKEN', 'sai')->api($uri)->assertOk();
    }

    public function test_locked_user_can_still_read_public_data(): void
    {
        $user = User::factory()->create();
        $user->lock(User::STATUS_BANNED);

        $this->actingAs($user)->api('home')->assertOk()->assertJsonPath('data.newProducts.0.slug', 'sp-mo');
    }

    // Nhóm C: phương thức không hỗ trợ và route lạ

    /** @return array<string, array{0: string, 1: string}> */
    public static function writeRequests(): array
    {
        $cases = [];
        foreach ([...self::publicEndpoints(), 'shops/shop-mo', 'products/sp-mo'] as $uri) {
            foreach (['POST', 'PUT', 'PATCH', 'DELETE'] as $method) {
                $cases["$method $uri"] = [$method, $uri];
            }
        }

        return $cases;
    }

    #[DataProvider('writeRequests')]
    public function test_write_methods_return_json_405_and_do_not_touch_the_database(string $method, string $uri): void
    {
        $before = $this->snapshot();

        $this->json($method, "/api/public/$uri", ['status' => 'ACTIVE', 'name' => 'hack'])
            ->assertStatus(405)
            ->assertHeader('Content-Type', 'application/json')
            ->assertJsonStructure(['message'])
            ->assertJsonMissingPath('exception');
        $this->assertSame($before, $this->snapshot());
    }

    public function test_errors_are_json_even_without_an_accept_header(): void
    {
        $this->get('/api/public/khong-co')->assertNotFound()->assertHeader('Content-Type', 'application/json');
        $this->get('/api/public/shops/khong-co')->assertNotFound()
            ->assertHeader('Content-Type', 'application/json')
            ->assertExactJson(['message' => 'Không tìm thấy cửa hàng.']);
        $this->get('/api/public/products?perPage=0')->assertUnprocessable()
            ->assertHeader('Content-Type', 'application/json')
            ->assertJsonValidationErrors('perPage');
        $this->delete('/api/public/categories')->assertStatus(405)->assertHeader('Content-Type', 'application/json');
    }

    public function test_unknown_public_route_returns_json_404(): void
    {
        $this->api('khong-co')->assertNotFound()->assertJsonStructure(['message'])->assertJsonMissingPath('data');
        $this->api('shops/shop-mo/products')->assertNotFound()->assertJsonStructure(['message']);
    }

    /** @return array<string, list<array<string, mixed>>> */
    private function snapshot(): array
    {
        $tables = [];
        foreach (['categories', 'brands', 'systembanners', 'shops', 'products', 'product_variants', 'users'] as $table) {
            $tables[$table] = DB::table($table)->orderBy('id')->get()->map(fn ($row) => (array) $row)->all();
        }

        return $tables;
    }
}
