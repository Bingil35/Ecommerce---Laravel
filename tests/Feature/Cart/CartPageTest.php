<?php

namespace Tests\Feature\Cart;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Feature\Cart\Concerns\BuildsCart;
use Tests\TestCase;

/**
 * Trang giỏ hàng (SCRUM-92): cần đăng nhập, nhận giỏ ban đầu làm props, luôn giao diện sáng.
 */
class CartPageTest extends TestCase
{
    use BuildsCart;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
    }

    public function test_guests_are_sent_to_login(): void
    {
        $this->get('/cart')->assertRedirect(route('login'));
    }

    public function test_customers_get_their_cart_as_props(): void
    {
        $buyer = $this->customer();
        $this->addToCart($buyer, $this->sellable($this->openShop(['slug' => 'shop-go']), 'ban', '125000'), 2)->assertCreated();

        $this->actingAs($buyer)->get('/cart')->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('storefront/cart')
            ->where('cart.subtotal', '250000.00')
            ->where('cart.shops.0.shop.slug', 'shop-go')
            ->where('cart.shops.0.items.0.quantity', 2));
    }

    public function test_the_page_is_always_light(): void
    {
        $html = $this->actingAs($this->customer())->withUnencryptedCookie('appearance', 'dark')->get('/cart')->assertOk()->getContent();

        $this->assertStringContainsString('data-light-only', (string) $html);
        $this->assertStringNotContainsString('class="dark"', (string) $html);
    }
}
