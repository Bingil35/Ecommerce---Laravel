<?php

namespace Tests\Feature\Storefront;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Feature\Public\Concerns\BuildsPublicCatalog;
use Tests\TestCase;

/**
 * Trang chi tiết sản phẩm (SCRUM-80) chỉ render khung; dữ liệu lấy từ /api/public/products/{slug}.
 */
class ProductDetailPageTest extends TestCase
{
    use BuildsPublicCatalog;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
    }

    public function test_the_page_opens_for_guests_with_only_the_slug(): void
    {
        $this->product($this->openShop(), 'ao');

        $this->get('/products/ao')->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('storefront/product')
            ->where('slug', 'ao')
            ->where('auth.user', null)
            ->missing('product'));
    }

    public function test_products_that_do_not_exist_or_are_not_for_sale_return_404(): void
    {
        $this->product($this->openShop(), 'cho-duyet', ['status' => 'PENDING']);

        // Vẫn render trang để khách thấy thông báo, nhưng mã HTTP là 404 cho crawler và công cụ kiểm tra link.
        foreach (['khong-co', 'cho-duyet'] as $slug) {
            $this->get("/products/$slug")->assertNotFound()->assertInertia(fn (Assert $page) => $page
                ->component('storefront/product')->where('slug', $slug));
        }
    }

    public function test_the_page_is_always_light(): void
    {
        $this->product($this->openShop(), 'ao');
        $html = $this->withUnencryptedCookie('appearance', 'dark')->get('/products/ao')->assertOk()->getContent();

        $this->assertStringContainsString('data-light-only', $html);
        $this->assertStringNotContainsString('class="dark"', $html);
    }

    public function test_the_product_list_is_still_served_at_products(): void
    {
        $this->get('/products?category=ao')->assertOk()->assertInertia(fn (Assert $page) => $page->component('storefront/products'));
    }
}
