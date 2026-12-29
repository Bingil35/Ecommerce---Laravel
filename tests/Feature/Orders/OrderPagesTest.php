<?php

namespace Tests\Feature\Orders;

use App\Http\Middleware\HandleInertiaRequests;
use App\Models\User;
use App\Services\Orders\CustomerOrders;
use App\Services\Reviews\ProductReviews;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;
use Mockery\MockInterface;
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
            ->where('orders.data.0.order_id', $this->order)
            ->where('orders.data.0.lines.0.quantity', 2)
            ->where('orders.data.0.order_code', DB::table('suborders')->where('order_id', $this->order)->value('order_code'))
            ->where('statuses.0', ['value' => 'PENDING', 'label' => 'Chờ xác nhận']));
        // Tham số sai: về danh sách đầy đủ.
        $this->get('/account/orders?status=SAI&page=-1')->assertOk()->assertInertia(fn (Assert $page) => $page
            ->where('status', null)->where('orders.current_page', 1));
    }

    public function test_pagination_is_clamped_and_initial_orders_stay_scoped_to_the_buyer(): void
    {
        $this->get('/account/orders?page=100')->assertOk()->assertInertia(fn (Assert $page) => $page
            ->where('orders.current_page', 1)->where('orders.data.0.order_id', $this->order));
        $this->actingAs($this->customer())->get('/account/orders')->assertOk()->assertInertia(fn (Assert $page) => $page
            ->has('orders.data', 0));
    }

    public function test_the_detail_page_is_only_for_the_buyer(): void
    {
        $suborder = DB::table('suborders')->where('order_id', $this->order)->value('id');
        $this->get("/account/orders/$suborder")->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('storefront/order')->where('order.id', $suborder)->where('order.total', '250000')
            ->where('order.status', 'PENDING')->has('order.lines', 1)->missing('order.suborders'));
        $this->get("/account/orders/{$this->order}")->assertRedirect('/account/orders/'.$suborder);
        $this->actingAs($this->customer())->get("/account/orders/$suborder")->assertNotFound();
        $this->get("/account/orders/{$this->order}")->assertNotFound();
        $this->assertSame(1, DB::table('orders')->count());
    }

    public function test_filter_partial_reload_does_not_query_notifications(): void
    {
        $this->mock(CustomerOrders::class, function (MockInterface $mock): void {
            $mock->shouldNotReceive('recentUpdates');
        });
        $this->mock(ProductReviews::class, function (MockInterface $mock): void {
            $mock->shouldNotReceive('recentNotifications');
        });
        $headers = ['X-Inertia' => 'true', 'X-Inertia-Partial-Component' => 'storefront/orders',
            'X-Inertia-Partial-Data' => 'orders,status'];
        $version = app(HandleInertiaRequests::class)->version(Request::create('/account/orders'));
        if ($version !== null) {
            $headers['X-Inertia-Version'] = $version;
        }
        $this->withHeaders($headers)->get('/account/orders?status=PENDING')->assertOk()
            ->assertJsonPath('props.orders.data.0.order_id', $this->order)
            ->assertJsonPath('props.status', 'PENDING')
            ->assertJsonMissingPath('props.updates')->assertJsonMissingPath('props.reviewUpdates');
    }

    public function test_guests_are_sent_to_login(): void
    {
        $this->app['auth']->forgetGuards();

        $this->get('/account/orders')->assertRedirect(route('login'));
        $this->get('/account/orders/'.Str::uuid())->assertRedirect(route('login'));
    }
}
