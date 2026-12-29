<?php

namespace Tests\Feature\Orders;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Feature\Cart\Concerns\BuildsCart;
use Tests\TestCase;

/**
 * Trang "Đơn hàng của tôi" và chi tiết đơn (SCRUM-96).
 */
class OrderPagesTest extends TestCase
{
    use BuildsCart;
    use RefreshDatabase;

    private User $buyer;

    private string $order;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->buyer = $this->customer();
        $shop = $this->openShop(['shop_name' => 'Shop Gỗ']);
        $item = (string) $this->addToCart($this->buyer, $this->sellable($shop, 'ban', '125000'), 2)->json('data.shops.0.items.0.id');
        $address = $this->buyer->addresses()->forceCreate([
            'user_id' => $this->buyer->id,
            'recipient_name' => 'A',
            'recipient_phone' => '0901234567',
            'province_city' => 'Hà Nội',
            'ward' => 'Phường Test',
            'address_detail' => '123 Đường Test',
            'is_default' => true,
        ]);
        $this->order = (string) $this->actingAs($this->buyer)->postJson('/api/customer/orders', ['items' => [$item], 'addressId' => $address->id])
            ->assertCreated()->json('data.orderId');
    }

    public function test_the_list_page_gets_orders_and_status_tabs(): void
    {
        $this->get('/account/orders?status=PENDING')->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('storefront/orders')
            ->where('status', 'PENDING')
            ->where('orders.items.0.id', $this->order)
            ->where('statuses.0', ['value' => 'PENDING', 'label' => 'Chờ xác nhận']));
        // Tham số sai: về danh sách đầy đủ.
        $this->get('/account/orders?status=SAI&page=-1')->assertOk()->assertInertia(fn (Assert $page) => $page
            ->where('status', null)->where('orders.pagination.page', 1));
    }

    public function test_the_detail_page_is_only_for_the_buyer(): void
    {
        $this->get("/account/orders/{$this->order}")->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('storefront/order')->where('order.total', '250000.00')->where('order.suborders.0.canCancel', true));
        $this->actingAs($this->customer())->get("/account/orders/{$this->order}")->assertNotFound();
        $this->assertSame(1, DB::table('orders')->count());
    }

    public function test_guests_are_sent_to_login(): void
    {
        $this->app['auth']->forgetGuards();

        $this->get('/account/orders')->assertRedirect(route('login'));
        $this->get('/account/orders/'.Str::uuid())->assertRedirect(route('login'));
    }
}
