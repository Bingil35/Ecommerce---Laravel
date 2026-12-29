<?php

namespace Tests\Feature\Orders;

use App\Models\Shop;
use App\Models\User;
use App\Models\UserAddress;
use App\Services\Orders\CancellationAudit;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Feature\Cart\Concerns\BuildsCart;
use Tests\TestCase;

/**
 * Đơn hàng của khách (SCRUM-95, SCRUM-97): xem, lịch sử, tự hủy có lý do và kiểm toán, xác nhận đã nhận.
 */
class CustomerOrderApiTest extends TestCase
{
    use BuildsCart;
    use RefreshDatabase;

    private Shop $wood;

    private Shop $cloth;

    private User $buyer;

    private UserAddress $address;

    /** @var array<string, string> */
    private array $variants = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->wood = $this->openShop(['shop_name' => 'Shop Gỗ']);
        $this->cloth = $this->openShop(['shop_name' => 'Shop Vải']);
        $this->buyer = $this->customer();
        $this->address = $this->buyer->addresses()->forceCreate([
            'user_id' => $this->buyer->id, 'recipient_name' => 'Nguyễn Văn A', 'recipient_phone' => '0912345678',
            'province_city' => 'Hà Nội', 'ward' => 'Phường Hoàn Kiếm', 'address_detail' => 'Số 1', 'is_default' => true,
        ]);
        $this->variants = [
            'ban' => $this->sellable($this->wood, 'ban', '100000', stock: 10, product: ['name' => 'Bàn']),
            'ao' => $this->sellable($this->cloth, 'ao', '80000', stock: 10, product: ['name' => 'Áo']),
        ];
    }

    /**
     * Đặt một đơn qua API checkout thật.
     *
     * @param  array<string, int>  $quantities  biến thể => số lượng
     * @param  array<string, string>  $coupons
     */
    private function order(array $quantities, array $coupons = []): string
    {
        $items = [];
        foreach ($quantities as $name => $quantity) {
            $items[] = collect($this->addToCart($this->buyer, $this->variants[$name], $quantity)->assertCreated()->json('data.shops'))
                ->flatMap(fn (array $shop) => $shop['items'])->firstWhere('variantId', $this->variants[$name])['id'];
        }

        return (string) $this->actingAs($this->buyer)->postJson('/api/customer/orders', [
            'items' => $items, 'addressId' => $this->address->id, 'coupons' => $coupons,
        ])->assertCreated()->json('data.orderId');
    }

    private function suborder(string $order, Shop $shop): string
    {
        return (string) DB::table('suborders')->where('order_id', $order)->where('shop_id', $shop->id)->value('id');
    }

    private function cancel(string $suborder, string $reason = 'Đổi ý, không mua nữa'): TestResponse
    {
        return $this->actingAs($this->buyer)->postJson("/api/customer/orders/sub-orders/$suborder/cancel", ['reason' => $reason]);
    }

    private function reserved(string $name): int
    {
        return (int) DB::table('inventories')->where('variant_id', $this->variants[$name])->value('reserved_quantity');
    }

    public function test_the_list_shows_the_buyers_orders_newest_first_and_filters_by_status(): void
    {
        $first = $this->order(['ban' => 1]);
        $this->travel(1)->minutes();
        $second = $this->order(['ban' => 2, 'ao' => 1]);
        $this->cancel($this->suborder($second, $this->cloth))->assertOk();
        $this->travel(1)->minutes();
        $this->order(['ao' => 1]);
        $stranger = $this->customer();

        $list = $this->actingAs($this->buyer)->getJson('/api/customer/orders')->assertOk()->json('data');
        $this->assertSame(3, $list['pagination']['total']);
        $this->assertSame($second, $list['items'][1]['id']);
        $this->assertSame([['Shop Gỗ', 'PENDING', 2], ['Shop Vải', 'CANCELLED', 1]], array_map(
            fn (array $s) => [$s['shop']['name'], $s['status'], $s['itemCount']], $list['items'][1]['suborders']));

        $cancelled = $this->getJson('/api/customer/orders?status=CANCELLED')->assertOk()->json('data');
        $this->assertSame([$second], array_column($cancelled['items'], 'id'));
        $this->assertSame(['Shop Vải'], array_map(fn (array $s) => $s['shop']['name'], $cancelled['items'][0]['suborders']));
        $this->getJson('/api/customer/orders?status=SAI')->assertUnprocessable()->assertJsonPath('errors.status.0', 'Trạng thái đơn hàng không hợp lệ.');
        $this->actingAs($stranger)->getJson('/api/customer/orders')->assertOk()->assertJsonPath('data.items', []);
        $this->assertNotSame($first, $second);
    }

    public function test_detail_shows_items_address_voucher_and_status_history(): void
    {
        $this->coupon($this->wood, 'GIAM10K');
        $order = $this->order(['ban' => 2], [$this->wood->id => 'GIAM10K']);

        $data = $this->actingAs($this->buyer)->getJson("/api/customer/orders/$order")->assertOk()->json('data');

        $this->assertSame(['COD', 'PENDING', '200000.00', '10000.00', '190000.00'],
            [$data['paymentMethod'], $data['paymentStatus'], $data['subtotal'], $data['discountAmount'], $data['total']]);
        $this->assertSame('Số 1, Phường Hoàn Kiếm, Hà Nội', $data['address']['line']);
        $suborder = $data['suborders'][0];
        $this->assertSame(['Chờ xác nhận', true, false, 'GIAM10K'], [$suborder['statusLabel'], $suborder['canCancel'], $suborder['canConfirmReceived'], $suborder['voucherCode']]);
        $this->assertSame([['Bàn', 'ban', '100000.00', 2, '200000.00']], array_map(
            fn (array $i) => [$i['productName'], $i['productSlug'], $i['price'], $i['quantity'], $i['lineTotal']], $suborder['items']));
        $this->assertSame([[null, 'PENDING', 'Bạn']], array_map(fn (array $h) => [$h['oldStatus'], $h['newStatus'], $h['actor']], $suborder['history']));
    }

    public function test_cancelling_releases_stock_returns_the_voucher_records_history_audit_and_tells_the_shop(): void
    {
        $coupon = $this->coupon($this->wood, 'GIAM10K', ['usage_limit' => 1]);
        $order = $this->order(['ban' => 3, 'ao' => 1], [$this->wood->id => 'GIAM10K']);
        $this->assertSame([3, 1], [$this->reserved('ban'), $coupon->fresh()?->used_count]);

        $data = $this->cancel($this->suborder($order, $this->wood), '  Đặt nhầm số lượng  ')->assertOk()
            ->assertJsonPath('message', 'Đã hủy đơn hàng.')->json('data');

        $this->assertSame(['CANCELLED', 'Đã hủy', false], [$data['suborders'][0]['status'], $data['suborders'][0]['statusLabel'], $data['suborders'][0]['canCancel']]);
        // Tổng đơn chỉ còn đơn con chưa hủy.
        $this->assertSame(['80000.00', '0.00', '80000.00', 'PENDING'], [$data['subtotal'], $data['discountAmount'], $data['total'], $data['paymentStatus']]);
        $this->assertSame([0, 1], [$this->reserved('ban'), $this->reserved('ao')]);
        $this->assertSame(10, (int) DB::table('inventories')->where('variant_id', $this->variants['ban'])->value('quantity'));
        $this->assertSame(1, DB::table('inventory_movements')->where('type', 'cancel')->count());
        // Hoàn lượt voucher: khách khác dùng lại được.
        $this->assertSame([0, 1], [$coupon->fresh()?->used_count, DB::table('couponredemtions')->count()]);
        $this->assertNotNull(DB::table('couponredemtions')->value('released_at'));
        $this->assertSame(['PENDING', 'CANCELLED', 'Khách hủy đơn: Đặt nhầm số lượng'], array_values((array) DB::table('orderstatushistories')
            ->where('new_status', 'CANCELLED')->sole(['old_status', 'new_status', 'note'])));
        $audit = DB::table('ordercancellationaudits')->sole();
        $this->assertSame([$this->buyer->id, $order, $coupon->id, 'Đặt nhầm số lượng', 'LEVEL_1'],
            [(int) $audit->user_id, $audit->order_id, $audit->coupon_id, $audit->cancellation_reason, $audit->risk_level]);
        $this->assertSame(1, DB::table('notifications')->where('user_id', $this->wood->owner_user_id)
            ->where('reference_type', 'SUBORDER')->where('reference_id', $this->suborder($order, $this->wood))->count());
    }

    public function test_cancelling_every_suborder_cancels_the_payment(): void
    {
        $order = $this->order(['ban' => 1, 'ao' => 1]);

        $this->cancel($this->suborder($order, $this->wood))->assertOk();
        $this->cancel($this->suborder($order, $this->cloth))->assertOk()->assertJsonPath('data.paymentStatus', 'CANCELLED')
            ->assertJsonPath('data.total', '0.00');
        // Một đơn nhiều shop chỉ tính là một lần hủy khi chấm điểm.
        $this->assertSame([1, 1], DB::table('ordercancellationaudits')->orderBy('created_at')->pluck('weekly_event_count')->map(fn ($v) => (int) $v)->all());
    }

    /** @return array<string, array{0: string, 1: string}> */
    public static function notCancellable(): array
    {
        return [
            'đang giao' => ['SHIPPING', 'Không thể hủy đơn đang ở trạng thái "Đang giao". Vui lòng liên hệ cửa hàng.'],
            'đã giao' => ['DELIVERED', 'Không thể hủy đơn đang ở trạng thái "Đã giao". Vui lòng liên hệ cửa hàng.'],
            'đã hủy' => ['CANCELLED', 'Đơn này đã được hủy trước đó.'],
        ];
    }

    #[DataProvider('notCancellable')]
    public function test_orders_past_pending_cannot_be_cancelled(string $status, string $message): void
    {
        $suborder = $this->suborder($this->order(['ban' => 2]), $this->wood);
        DB::table('suborders')->where('id', $suborder)->update(['status' => $status]);

        $this->cancel($suborder)->assertUnprocessable()->assertJsonPath('errors.status.0', $message);
        $this->assertSame([2, 0], [$this->reserved('ban'), DB::table('ordercancellationaudits')->count()]);
    }

    public function test_a_reason_is_required_and_strangers_get_404(): void
    {
        $suborder = $this->suborder($this->order(['ban' => 1]), $this->wood);

        $this->cancel($suborder, '   ')->assertUnprocessable()->assertJsonPath('errors.reason.0', 'Vui lòng cho biết lý do hủy đơn.');
        $this->cancel($suborder, 'abc')->assertUnprocessable()->assertJsonPath('errors.reason.0', 'Lý do hủy cần ít nhất 5 ký tự.');
        $this->actingAs($this->customer())->postJson("/api/customer/orders/sub-orders/$suborder/cancel", ['reason' => 'Không phải của tôi'])
            ->assertNotFound()->assertJsonPath('message', 'Không tìm thấy đơn hàng.');
        $this->getJson('/api/customer/orders/'.DB::table('orders')->value('id'))->assertNotFound();
        $this->assertSame('PENDING', DB::table('suborders')->where('id', $suborder)->value('status'));
    }

    public function test_confirming_receipt_finishes_the_sale_and_pays_cod_when_every_shop_is_done(): void
    {
        $order = $this->order(['ban' => 2, 'ao' => 1]);
        $wood = $this->suborder($order, $this->wood);
        $cloth = $this->suborder($order, $this->cloth);

        $confirm = fn (string $suborder) => $this->actingAs($this->buyer)->postJson("/api/customer/orders/sub-orders/$suborder/confirm-received");
        $confirm($wood)->assertUnprocessable()->assertJsonPath('errors.status.0', 'Chỉ xác nhận được khi đơn đang giao (hiện tại: Chờ xác nhận).');

        DB::table('suborders')->where('order_id', $order)->update(['status' => 'SHIPPING']);
        $confirm($wood)->assertOk()->assertJsonPath('message', 'Đã xác nhận nhận hàng.')->assertJsonPath('data.paymentStatus', 'PENDING');
        // Giao thành công: trừ hẳn tồn, bỏ phần giữ, cộng đã bán.
        $this->assertSame([8, 0, 2], array_map('intval', array_values((array) DB::table('inventories')
            ->where('variant_id', $this->variants['ban'])->first(['quantity', 'reserved_quantity', 'sold_quantity']))));
        $this->assertSame(1, DB::table('inventory_movements')->where('type', 'sale')->count());

        $confirm($wood)->assertUnprocessable()->assertJsonPath('errors.status.0', 'Bạn đã xác nhận nhận đơn này trước đó.');
        $data = $confirm($cloth)->assertOk()->json('data');
        $this->assertSame('PAID', $data['paymentStatus']);
        $this->assertSame([['SHIPPING', 'DELIVERED', 'Bạn']], array_map(fn (array $h) => [$h['oldStatus'], $h['newStatus'], $h['actor']],
            array_slice($data['suborders'][0]['history'], 1)));
    }

    public function test_cod_is_paid_when_the_remaining_shops_are_delivered_after_one_was_cancelled(): void
    {
        $order = $this->order(['ban' => 1, 'ao' => 1]);
        $this->cancel($this->suborder($order, $this->cloth))->assertOk();
        DB::table('suborders')->where('id', $this->suborder($order, $this->wood))->update(['status' => 'SHIPPING']);

        $this->actingAs($this->buyer)->postJson('/api/customer/orders/sub-orders/'.$this->suborder($order, $this->wood).'/confirm-received')
            ->assertOk()->assertJsonPath('data.paymentStatus', 'PAID');
    }

    public function test_cod_is_paid_when_the_last_pending_shop_is_cancelled_after_the_others_were_received(): void
    {
        $order = $this->order(['ban' => 1, 'ao' => 1]);
        $wood = $this->suborder($order, $this->wood);
        DB::table('suborders')->where('id', $wood)->update(['status' => 'SHIPPING']);

        // Nhận hàng shop Gỗ trước: shop Vải vẫn chờ xác nhận nên đơn tổng chưa thanh toán.
        $this->actingAs($this->buyer)->postJson("/api/customer/orders/sub-orders/$wood/confirm-received")
            ->assertOk()->assertJsonPath('data.paymentStatus', 'PENDING');

        // Hủy shop Vải sau: mọi đơn con còn lại đều đã giao, COD đã thu tiền.
        $data = $this->cancel($this->suborder($order, $this->cloth))->assertOk()->json('data');
        $this->assertSame('PAID', $data['paymentStatus']);
        $this->assertSame((string) DB::table('suborders')->where('id', $wood)->value('total_amount'), (string) DB::table('orders')->where('id', $order)->value('total_amount'));
        $this->assertSame('PAID', DB::table('orders')->where('id', $order)->value('payment_status'));
    }

    public function test_guests_cannot_see_or_change_orders(): void
    {
        $this->getJson('/api/customer/orders')->assertUnauthorized();
        $this->postJson('/api/customer/orders/sub-orders/'.Str::uuid().'/cancel', ['reason' => 'Đổi ý rồi'])->assertUnauthorized();
        $this->postJson('/api/customer/orders/sub-orders/'.Str::uuid().'/confirm-received')->assertUnauthorized();
    }

    public function test_risk_score_follows_the_spring_thresholds(): void
    {
        $this->assertSame([5, 'LEVEL_1'], [CancellationAudit::score(1, 1, 1), CancellationAudit::level(5)]);
        $this->assertSame([15, 'YELLOW'], [CancellationAudit::score(15, 4, 3), CancellationAudit::level(15)]);
        $this->assertSame([20, 'RED'], [CancellationAudit::score(5, 4, 5), CancellationAudit::level(20)]);
        $this->assertSame([38, 'BLACK'], [CancellationAudit::score(1, 6, 10), CancellationAudit::level(38)]);
    }
}
