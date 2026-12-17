<?php

namespace Tests\Feature\Storefront;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/**
 * Trang chi tiết sản phẩm (SCRUM-80) chỉ render khung; dữ liệu lấy từ /api/public/products/{slug}.
 */
class ProductDetailPageTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
    }

    public function test_the_page_opens_for_guests_with_only_the_slug(): void
    {
        // Slug không tồn tại vẫn mở được khung; API trả 404 và trang hiện thông báo phía client.
        $this->get('/products/khong-co')->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('storefront/product')
            ->where('slug', 'khong-co')
            ->where('auth.user', null)
            ->missing('product'));
    }

    public function test_the_page_is_always_light(): void
    {
        $html = $this->withUnencryptedCookie('appearance', 'dark')->get('/products/ao')->assertOk()->getContent();

        $this->assertStringContainsString('data-light-only', $html);
        $this->assertStringNotContainsString('class="dark"', $html);
    }

    public function test_the_product_list_is_still_served_at_products(): void
    {
        $this->get('/products?category=ao')->assertOk()->assertInertia(fn (Assert $page) => $page->component('storefront/products'));
    }
}
