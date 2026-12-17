<?php

namespace Tests\Feature\Checkout;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Feature\Cart\Concerns\BuildsCart;
use Tests\TestCase;

/**
 * Trang thanh toán và trang đặt hàng thành công (SCRUM-92).
 */
class CheckoutPagesTest extends TestCase
{
    use BuildsCart;
    use RefreshDatabase;

    private User $buyer;

    private string $item;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->buyer = $this->customer();
        $shop = $this->openShop(['shop_name' => 'Shop Gỗ']);
        $this->item = (string) $this->addToCart($this->buyer, $this->sellable($shop, 'ban', '125000'), 2)->json('data.shops.0.items.0.id');
        $this->buyer->addresses()->forceCreate(['user_id' => $this->buyer->id, 'recipient_name' => 'A', 'is_default' => true]);
    }

    public function test_checkout_shows_the_preview_and_the_buyers_addresses(): void
    {
        $this->actingAs($this->buyer)->get('/checkout?items[]='.$this->item)->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('storefront/checkout')
            ->where('error', null)
            ->where('preview.total', '250000.00')
            ->where('preview.shops.0.shop.name', 'Shop Gỗ')
            ->has('addresses', 1)
            ->where('addresses.0.recipientName', 'A'));
    }

    public function test_checkout_explains_when_nothing_valid_was_selected(): void
    {
        $this->actingAs($this->buyer)->get('/checkout')->assertOk()->assertInertia(fn (Assert $page) => $page
            ->where('preview', null)->where('error', 'Không có sản phẩm hợp lệ để đặt. Vui lòng chọn lại trong giỏ hàng.'));
        $this->get('/checkout?items[]='.Str::uuid())->assertOk()->assertInertia(fn (Assert $page) => $page
            ->where('preview', null)->where('error', 'Một số sản phẩm không còn trong giỏ hàng. Vui lòng tải lại giỏ hàng.'));
    }

    public function test_only_the_buyer_sees_the_order_placed_page(): void
    {
        $address = (string) DB::table('useraddresses')->value('id');
        $order = $this->actingAs($this->buyer)->postJson('/api/customer/orders', ['items' => [$this->item], 'addressId' => $address])
            ->assertCreated()->json('data.orderId');

        $this->get("/orders/$order/placed")->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('storefront/order-placed')
            ->where('order.total', '250000.00')
            ->where('order.suborders.0.shopName', 'Shop Gỗ')
            ->where('order.suborders.0.items.0.quantity', 2)
            ->where('order.suborders.0.items.0.total', '250000.00')
            ->where('order.address.recipientName', 'A'));
        $this->actingAs($this->customer())->get("/orders/$order/placed")->assertNotFound();
    }

    public function test_guests_are_sent_to_login(): void
    {
        $this->app['auth']->forgetGuards();

        $this->get('/checkout')->assertRedirect(route('login'));
        $this->get('/orders/'.Str::uuid().'/placed')->assertRedirect(route('login'));
    }
}
