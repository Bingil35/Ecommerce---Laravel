<?php

namespace Tests\Feature\Checkout;

use App\Http\Controllers\CheckoutPageController;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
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
        $this->buyer->addresses()->forceCreate([
            'user_id' => $this->buyer->id,
            'recipient_name' => 'A',
            'recipient_phone' => '0901234567',
            'province_city' => 'Hà Nội',
            'ward' => 'Phường Test',
            'address_detail' => '123 Đường Test',
            'is_default' => true,
        ]);
    }

    /**
     * Gửi lựa chọn như nút "Mua hàng" ở trang giỏ; trả về địa chỉ trang thanh toán (có mã lựa chọn).
     *
     * @param  list<string>  $items
     */
    private function select(array $items): string
    {
        $location = (string) $this->post('/checkout', ['items' => $items])->assertRedirect()->assertSessionHasNoErrors()->headers->get('Location');
        $this->assertMatchesRegularExpression('#/checkout\?selection=[A-Za-z0-9]{20}\z#', $location);

        return $location;
    }

    /** @return array<string, array{items: list<string>}> các lựa chọn đang giữ của người mua */
    private function selections(): array
    {
        return (array) Cache::get(CheckoutPageController::SELECTIONS.$this->buyer->id);
    }

    public function test_checkout_shows_the_preview_and_the_buyers_addresses(): void
    {
        $this->actingAs($this->buyer);
        $url = $this->select([$this->item]);

        // Lựa chọn được lưu lại: tải lại trang thanh toán vẫn thấy đúng các dòng đã chọn.
        foreach ([1, 2] as $visit) {
            $this->get($url)->assertOk()->assertInertia(fn (Assert $page) => $page
                ->component('storefront/checkout')
                ->where('error', null)
                ->where('preview.total', '250000.00')
                ->where('preview.shops.0.shop.name', 'Shop Gỗ')
                ->has('addresses', 1)
                ->where('addresses.0.recipientName', 'A'));
        }
    }

    public function test_checkout_explains_when_nothing_valid_was_selected(): void
    {
        $this->actingAs($this->buyer);
        $nothing = 'Không có sản phẩm hợp lệ để đặt. Vui lòng chọn lại trong giỏ hàng.';
        foreach (['/checkout', '/checkout?selection=khongcoma'] as $url) {
            $this->get($url)->assertOk()->assertInertia(fn (Assert $page) => $page->where('preview', null)->where('error', $nothing));
        }

        $this->get($this->select([(string) Str::uuid()]))->assertOk()->assertInertia(fn (Assert $page) => $page
            ->where('preview', null)->where('error', 'Một số sản phẩm không còn trong giỏ hàng. Vui lòng tải lại giỏ hàng.'));
    }

    public function test_each_tab_keeps_its_own_selection(): void
    {
        $shop = $this->openShop(['shop_name' => 'Shop Vải']);
        $variant = $this->sellable($shop, 'ao', '80000');
        $other = (string) collect($this->addToCart($this->buyer, $variant)->json('data.shops'))
            ->flatMap(fn (array $group) => $group['items'])->firstWhere('variantId', $variant)['id'];
        $this->actingAs($this->buyer);

        // Tab đầu mở thanh toán nhóm A, tab thứ hai mở nhóm B, rồi tải lại tab đầu: vẫn là nhóm A.
        $first = $this->select([$this->item]);
        $second = $this->select([$other]);

        $this->get($first)->assertOk()->assertInertia(fn (Assert $page) => $page
            ->where('preview.total', '250000.00')->where('preview.shops.0.shop.name', 'Shop Gỗ'));
        $this->get($second)->assertOk()->assertInertia(fn (Assert $page) => $page
            ->where('preview.total', '80000.00')->where('preview.shops.0.shop.name', 'Shop Vải'));
    }

    public function test_a_request_saving_an_older_session_does_not_lose_the_selection(): void
    {
        $this->actingAs($this->buyer);
        $url = $this->select([$this->item]);

        // Request khác chạy cùng lúc đã đọc session trước khi có lựa chọn, rồi ghi lại bản cũ đó lúc kết thúc.
        $this->app['session.store']->flush();

        $this->get($url)->assertOk()->assertInertia(fn (Assert $page) => $page->where('error', null)->where('preview.total', '250000.00'));
    }

    public function test_another_account_cannot_open_the_selection(): void
    {
        $url = $this->actingAs($this->buyer)->select([$this->item]);

        $this->actingAs($this->customer())->get($url)->assertOk()->assertInertia(fn (Assert $page) => $page
            ->where('preview', null)->where('error', 'Không có sản phẩm hợp lệ để đặt. Vui lòng chọn lại trong giỏ hàng.'));
    }

    public function test_up_to_200_lines_can_be_sent_to_checkout_at_once(): void
    {
        $lines = fn (int $count) => array_map(fn () => (string) Str::uuid(), range(1, $count));
        $this->actingAs($this->buyer);

        $this->select($lines(200));
        $this->assertCount(200, collect($this->selections())->last()['items']);

        $this->from('/cart')->post('/checkout', ['items' => $lines(201)])->assertRedirect('/cart')
            ->assertSessionHasErrors(['items' => 'Mỗi đơn chỉ đặt tối đa 200 dòng sản phẩm.']);
        // Yêu cầu sai không tạo lựa chọn mới và không đụng lựa chọn cũ.
        $this->assertCount(1, $this->selections());
    }

    public function test_only_the_latest_10_selections_are_kept(): void
    {
        $this->actingAs($this->buyer);
        $urls = array_map(fn () => $this->select([$this->item]), range(1, 11));

        $this->assertCount(CheckoutPageController::MAX_SELECTIONS, $this->selections());
        $this->get($urls[0])->assertOk()->assertInertia(fn (Assert $page) => $page->where('preview', null));
        $this->get($urls[10])->assertOk()->assertInertia(fn (Assert $page) => $page->where('preview.total', '250000.00'));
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
        $this->post('/checkout', ['items' => [$this->item]])->assertRedirect(route('login'));
        $this->get('/orders/'.Str::uuid().'/placed')->assertRedirect(route('login'));
    }
}
