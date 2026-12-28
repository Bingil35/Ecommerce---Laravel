<?php

namespace Tests\Feature\Storefront;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class StorefrontPagesTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
    }

    public function test_guests_can_open_home_and_product_list_without_server_side_catalog_props(): void
    {
        $this->get('/')->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('welcome')->where('auth.user', null)
            ->missing('products')->missing('categories')->missing('banners'));

        // Slug sai do API trả 404 phía client; trang khung luôn mở được.
        $this->get('/products?category=khong-co&page=2')->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('storefront/products'));

        // Trang tìm kiếm (SCRUM-76): tham số sai do client bỏ qua, trang khung luôn mở được.
        $this->get('/search?q=%25ao&sort=khong-co&page=-1')->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('storefront/search')->missing('products'));
    }

    public function test_legacy_home_filter_links_redirect_to_the_product_list_with_their_query(): void
    {
        $this->get('/?category=ao-thun&page=2')->assertMovedPermanently()
            ->assertRedirect('/products?category=ao-thun&page=2');
        $this->get('/?brand=sen&featured=1')->assertMovedPermanently()
            ->assertRedirect('/products?brand=sen&featured=1');
        // Query khác không phải bộ lọc cũ: vẫn là trang chủ.
        $this->get('/?utm_source=mail')->assertOk()->assertInertia(fn (Assert $page) => $page->component('welcome'));
    }

    public function test_storefront_is_always_light_while_other_pages_follow_the_appearance_cookie(): void
    {
        foreach (['/', '/products', '/search', '/flash-sales'] as $url) {
            $html = $this->withUnencryptedCookie('appearance', 'dark')->get($url)->assertOk()->getContent();
            $this->assertStringContainsString('data-light-only', $html);
            $this->assertStringNotContainsString('class="dark"', $html);
        }

        $this->withUnencryptedCookie('appearance', 'dark')->get('/dieu-khoan-su-dung')
            ->assertOk()->assertSee('class="dark"', false)->assertDontSee('data-light-only', false);
    }

    public function test_header_receives_the_signed_in_user(): void
    {
        $user = User::factory()->create(['name' => 'admin1']);
        $user->assignRole('ADMIN');

        $this->actingAs($user)->get('/')->assertInertia(fn (Assert $page) => $page
            ->where('auth.user.name', 'admin1')->where('auth.roles', ['ADMIN']));
    }
}
