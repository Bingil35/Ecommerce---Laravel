<?php

namespace Tests\Feature\Checkout;

use App\Models\Shop;
use App\Models\User;
use App\Models\UserAddress;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Tests\Feature\Cart\Concerns\BuildsCart;
use Tests\TestCase;

/**
 * Xem trước và đặt đơn COD (SCRUM-91, SCRUM-93): tính lại giá, giữ hàng, voucher, đơn tổng/đơn con, tất cả hoặc không gì cả.
 */
class CheckoutApiTest extends TestCase
{
    use BuildsCart;
    use RefreshDatabase;

    private Shop $wood;

    private Shop $cloth;

    private User $buyer;

    private UserAddress $address;

    /** @var array<string, string> tên => id dòng giỏ */
    private array $items = [];

    /** @var array<string, string> tên => id biến thể */
    private array $variants = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->wood = $this->openShop(['shop_name' => 'Shop Gỗ']);
        $this->cloth = $this->openShop(['shop_name' => 'Shop Vải']);
        $this->buyer = $this->customer();
        $this->address = $this->buyer->addresses()->forceCreate([
            'user_id' => $this->buyer->id, 'recipient_name' => 'Nguyễn Văn A', 'recipient_phone' => '0912345678',
            'province_city' => 'Hà Nội', 'province_code' => '01', 'ward' => 'Phường Hoàn Kiếm', 'ward_code' => '00070',
            'address_detail' => 'Số 1 Lý Thái Tổ', 'is_default' => true,
        ]);

        foreach ([['ban', $this->wood, '100000.00', 2], ['ghe', $this->wood, '50000.50', 1], ['ao', $this->cloth, '80000.00', 3]] as $i => [$name, $shop, $price, $qty]) {
            $this->variants[$name] = $this->sellable($shop, $name, $price, stock: 10, product: ['name' => Str::headline($name)]);
            $this->travel(1)->seconds();
            $items = collect($this->addToCart($this->buyer, $this->variants[$name], $qty)->assertCreated()->json('data.shops'))
                ->flatMap(fn (array $shop) => $shop['items']);
            $this->items[$name] = (string) $items->firstWhere('variantId', $this->variants[$name])['id'];
        }
    }

    /**
     * @param  list<string>  $names
     * @param  array<string, string>  $coupons
     */
    private function preview(array $names, array $coupons = []): TestResponse
    {
        return $this->actingAs($this->buyer)->postJson('/api/customer/checkout/preview', [
            'items' => array_map(fn (string $name) => $this->items[$name], $names), 'coupons' => $coupons,
        ]);
    }

    /**
     * @param  list<string>  $names
     * @param  array<string, mixed>  $extra
     */
    private function place(array $names, array $extra = []): TestResponse
    {
        return $this->actingAs($this->buyer)->postJson('/api/customer/orders', [
            'items' => array_map(fn (string $name) => $this->items[$name], $names), 'addressId' => $this->address->id, ...$extra,
        ]);
    }

    /** @return array{orders: int, reserved: int, used: int, cart: int} */
    private function snapshot(): array
    {
        return [
            'orders' => DB::table('orders')->count() + DB::table('suborders')->count() + DB::table('orderdetails')->count(),
            'reserved' => (int) DB::table('inventories')->sum('reserved_quantity'),
            'used' => (int) DB::table('coupons')->sum('used_count'),
            'cart' => DB::table('cartdetails')->count(),
        ];
    }

    public function test_restricted_buyer_can_only_checkout_without_a_coupon(): void
    {
        $this->coupon($this->wood, 'GIAM10', ['discount_type' => 'PERCENTAGE', 'discount_value' => 10]);
        $codes = [$this->wood->id => 'GIAM10'];
        $this->preview(['ban'], $codes)->assertOk()->assertJsonPath('data.shops.0.voucher.code', 'GIAM10');
        $admin = User::factory()->create();
        $admin->assignRole('ADMIN');
        $this->actingAs($admin)->postJson('/api/admin/coupon-restrictions', ['email' => $this->buyer->email, 'reason' => 'Abuse'])->assertOk();
        $this->actingAs($this->buyer);
        $before = $this->snapshot();
        $this->place(['ban'], ['coupons' => $codes])->assertUnprocessable()->assertJsonValidationErrors('coupons.'.$this->wood->id);
        $this->assertSame($before, $this->snapshot());
        $this->buyer->refresh();
        $this->preview(['ban'], $codes)->assertOk()->assertJsonPath('data.shops.0.voucher', null);
        $this->place(['ban'])->assertCreated();
    }

    public function test_preview_recalculates_each_shop_with_its_voucher(): void
    {
        $this->coupon($this->wood, 'GIAM10', ['discount_type' => 'PERCENTAGE', 'discount_value' => 10]);

        $data = $this->preview(['ban', 'ghe', 'ao'], [$this->wood->id => 'giam10', $this->cloth->id => 'KHONGCO'])->assertOk()->json('data');

        $this->assertSame(['Shop Gỗ', '250000.50', ['code' => 'GIAM10', 'discountAmount' => '25000.05'], null, '225000.45'],
            [$data['shops'][0]['shop']['name'], $data['shops'][0]['subtotal'], $data['shops'][0]['voucher'], $data['shops'][0]['voucherError'], $data['shops'][0]['total']]);
        // Voucher sai không làm hỏng cả trang xem trước: chỉ báo lỗi ở shop đó.
        $this->assertSame([null, 'Mã voucher không tồn tại hoặc không áp dụng cho cửa hàng này.', '240000.00'],
            [$data['shops'][1]['voucher'], $data['shops'][1]['voucherError'], $data['shops'][1]['total']]);
        $this->assertSame(['490000.50', '25000.05', '465000.45', 6], [$data['subtotal'], $data['discountAmount'], $data['total'], $data['itemCount']]);
    }

    public function test_placing_creates_the_order_reserves_stock_and_clears_only_the_ordered_lines(): void
    {
        $response = $this->place(['ban', 'ao'], ['expectedTotal' => '440000.00'])->assertCreated()
            ->assertJsonPath('message', 'Đặt hàng thành công.')
            ->assertJsonPath('data.total', '440000.00')
            ->assertJsonPath('data.paymentMethod', 'COD');

        $order = DB::table('orders')->sole();
        $this->assertSame([$response->json('data.orderId'), $this->buyer->id, 'PENDING', '440000.00'],
            [$order->id, (int) $order->user_id, $order->payment_status, number_format((float) $order->total_amount, 2, '.', '')]);
        $this->assertMatchesRegularExpression('/\ADH\d{6}-[A-Z0-9]{6}\z/', $order->order_code);
        $this->assertSame('COD', DB::table('payments')->where('id', $order->payment_id)->value('payment_method'));
        $this->assertSame([[$this->wood->id, 200000.0], [$this->cloth->id, 240000.0]], DB::table('suborders')->orderBy('total_amount')
            ->get(['shop_id', 'total_amount'])->map(fn ($s) => [$s->shop_id, (float) $s->total_amount])->all());
        $this->assertSame(2, DB::table('orderstatushistories')->where('new_status', 'PENDING')->where('changed_by', $this->buyer->id)->count());
        $this->assertSame(['Nguyễn Văn A', 'Hà Nội', 'Phường Hoàn Kiếm'], array_values((array) DB::table('orderaddresses')->sole(['recipient_name', 'recipient_city', 'ward'])));
        // Giữ hàng: tồn chưa trừ, chỉ tăng số đang giữ; có ghi sổ biến động.
        $this->assertSame([10, 2], array_values((array) DB::table('inventories')->where('variant_id', $this->variants['ban'])->first(['quantity', 'reserved_quantity'])));
        $this->assertSame(2, DB::table('inventory_movements')->where('type', 'checkout')->count());
        // Dòng chưa chọn vẫn ở lại giỏ.
        $this->assertSame([$this->items['ghe']], DB::table('cartdetails')->pluck('id')->all());
    }

    public function test_the_voucher_is_used_once_and_its_discount_is_split_across_lines_to_the_cent(): void
    {
        $platform = $this->coupon($this->wood, 'GIAM10', ['shop_id' => null, 'scope' => 'PLATFORM']);
        $other = $this->coupon($this->cloth, 'GIAM10');
        $coupon = $this->coupon($this->wood, 'GIAM10', ['discount_type' => 'PERCENTAGE', 'discount_value' => 10]);

        $this->place(['ban', 'ghe'], ['coupons' => [$this->wood->id => 'GIAM10']])->assertCreated()
            ->assertJsonPath('data.discountAmount', '25000.05')->assertJsonPath('data.total', '225000.45');

        $this->assertSame(1, $coupon->fresh()?->used_count);
        $this->assertSame(0, $platform->fresh()?->used_count);
        $this->assertSame(0, $other->fresh()?->used_count);
        $this->assertDatabaseHas('couponredemtions', ['coupon_id' => $coupon->id]);
        $suborder = DB::table('suborders')->sole();
        $this->assertSame(1, DB::table('couponredemtions')->where('suborder_id', $suborder->id)->count());
        $this->assertEqualsWithDelta(25000.05, (float) DB::table('ordercouponallocations')->where('suborder_id', $suborder->id)->value('discount_amount'), 0.001);
        $lines = DB::table('orderdetails')->orderBy('product_name')->get(['product_name', 'price', 'quantity', 'discount_amount', 'total_amount']);
        // 200.000 và 50.000,50 nhận 20.000 và 5.000,05: tổng đúng bằng tiền giảm.
        $this->assertSame([['Ban', 2, '20000.00', '180000.00'], ['Ghe', 1, '5000.05', '45000.45']], $lines->map(fn ($l) => [
            $l->product_name, (int) $l->quantity, number_format((float) $l->discount_amount, 2, '.', ''), number_format((float) $l->total_amount, 2, '.', ''),
        ])->all());
    }

    public function test_submitting_twice_creates_only_one_order(): void
    {
        $this->place(['ban'])->assertCreated();

        $this->place(['ban'])->assertUnprocessable()
            ->assertJsonPath('errors.items.0', 'Một số sản phẩm không còn trong giỏ hàng. Vui lòng tải lại giỏ hàng.');
        $this->assertSame(1, DB::table('orders')->count());
        $this->assertSame(2, (int) DB::table('inventories')->where('variant_id', $this->variants['ban'])->value('reserved_quantity'));
    }

    public function test_a_changed_total_stops_the_order_without_writing_anything(): void
    {
        $before = $this->snapshot();
        DB::table('product_variants')->where('id', $this->variants['ban'])->update(['price' => 110000]);

        $this->place(['ban'], ['expectedTotal' => '200000.00'])->assertUnprocessable()
            ->assertJsonPath('errors.expectedTotal.0', 'Giá, tồn kho hoặc voucher vừa thay đổi. Vui lòng xem lại đơn hàng trước khi đặt.');
        $this->assertSame($before, $this->snapshot());
    }

    public function test_a_voucher_changed_while_ordering_stops_the_order_when_the_final_total_differs(): void
    {
        $coupon = $this->coupon($this->wood, 'GIAM50', ['discount_type' => 'PERCENTAGE', 'discount_value' => 50]);
        $before = $this->snapshot();
        // Shop sửa voucher còn 10% đúng lúc đơn đang được ghi: bước xem lại tính 50% (100.000 ₫),
        // lúc ghi nhận lượt dùng chỉ còn 10% (180.000 ₫).
        DB::connection()->beforeExecuting(function (string $query) use ($coupon): void {
            if (str_starts_with($query, 'insert into "suborders"')) {
                DB::table('coupons')->where('id', $coupon->id)->update(['discount_value' => 10]);
            }
        });

        $this->place(['ban'], ['coupons' => [$this->wood->id => 'GIAM50'], 'expectedTotal' => '100000.00'])->assertUnprocessable()
            ->assertJsonPath('errors.expectedTotal.0', 'Giá, tồn kho hoặc voucher vừa thay đổi. Vui lòng xem lại đơn hàng trước khi đặt.');

        // Không đơn nào được tạo với số tiền khách chưa xác nhận; lượt dùng voucher và hàng đã giữ đều hoàn tác.
        $this->assertSame($before, $this->snapshot());
        $this->assertSame([0, 0], [DB::table('couponredemtions')->count(), DB::table('payments')->count()]);
    }

    public function test_large_amounts_are_split_without_integer_overflow(): void
    {
        $variant = $this->sellable($this->wood, 'tu-go', '60000000.00', product: ['name' => 'Tu Go']);
        $item = collect($this->addToCart($this->buyer, $variant)->assertCreated()->json('data.shops'))
            ->flatMap(fn (array $shop) => $shop['items'])->firstWhere('variantId', $variant)['id'];
        $this->coupon($this->wood, 'GIAM50', ['discount_type' => 'PERCENTAGE', 'discount_value' => 50]);

        $this->actingAs($this->buyer)->postJson('/api/customer/orders', [
            'items' => [$item, $this->items['ban']], 'addressId' => $this->address->id,
            'coupons' => [$this->wood->id => 'GIAM50'], 'expectedTotal' => '30100000.00',
        ])->assertCreated()->assertJsonPath('data.discountAmount', '30100000.00')->assertJsonPath('data.total', '30100000.00');

        $this->assertSame(['Ban' => '100000.00', 'Tu Go' => '30000000.00'], DB::table('orderdetails')->orderBy('product_name')
            ->pluck('discount_amount', 'product_name')->map(fn ($amount) => number_format((float) $amount, 2, '.', ''))->all());
    }

    public function test_an_unusable_voucher_or_a_line_that_cannot_be_bought_stops_the_order(): void
    {
        $this->coupon($this->wood, 'DON1TR', ['minimum_order' => '1000000']);
        $before = $this->snapshot();

        $errors = $this->place(['ban'], ['coupons' => [$this->wood->id => 'DON1TR']])->assertUnprocessable()->json('errors');
        $this->assertSame(['Shop Gỗ: Mua thêm 800.000₫ để dùng mã này.'], $errors["coupons.{$this->wood->id}"]);

        DB::table('inventories')->where('variant_id', $this->variants['ao'])->update(['quantity' => 2]);
        $this->place(['ban', 'ao'])->assertUnprocessable()->assertJsonPath('errors.items.0', 'Ao: Chỉ còn 2 sản phẩm có thể mua.');

        DB::table('product_variants')->where('id', $this->variants['ghe'])->update(['status' => 'INACTIVE']);
        $this->place(['ghe'])->assertUnprocessable()->assertJsonPath('errors.items.0', 'Ghe: Sản phẩm hiện không bán.');
        $this->assertSame($before, $this->snapshot());
    }

    public function test_a_failure_while_writing_the_second_shop_rolls_back_the_whole_order(): void
    {
        $coupon = $this->coupon($this->wood, 'GIAM5K', ['discount_value' => 5000]);
        $before = $this->snapshot();
        $suborders = 0;
        // Hàng của shop thứ hai bị bán hết ngay sau khi đơn con đầu tiên đã ghi xong (tranh chấp tồn kho).
        DB::connection()->beforeExecuting(function (string $query) use (&$suborders): void {
            if (str_starts_with($query, 'insert into "suborders"') && ++$suborders === 2) {
                DB::table('inventories')->update(['reserved_quantity' => DB::raw('quantity')]);
            }
        });

        $this->place(['ban', 'ao'], ['coupons' => [$this->wood->id => 'GIAM5K']])->assertUnprocessable()
            ->assertJsonPath('errors.items.0', 'Ao: không đủ hàng để đặt, vui lòng giảm số lượng.');

        // Mọi thứ trong transaction đều được hoàn tác, kể cả hàng đã giữ cho shop đầu tiên.
        $this->assertSame(2, $suborders);
        $this->assertSame($before, $this->snapshot());
        $this->assertSame([0, 0, 0], [$coupon->fresh()?->used_count, DB::table('couponredemtions')->count(), DB::table('payments')->count()]);
    }

    public function test_items_and_addresses_must_belong_to_the_buyer(): void
    {
        $stranger = $this->customer();
        $foreignAddress = $stranger->addresses()->forceCreate(['user_id' => $stranger->id, 'recipient_name' => 'B', 'is_default' => true]);

        $this->place(['ban'], ['addressId' => $foreignAddress->id])->assertUnprocessable()
            ->assertJsonPath('errors.addressId.0', 'Vui lòng chọn địa chỉ nhận hàng trong sổ địa chỉ của bạn.');
        $this->actingAs($stranger)->postJson('/api/customer/orders', ['items' => [$this->items['ban']], 'addressId' => $foreignAddress->id])
            ->assertUnprocessable()->assertJsonPath('errors.items.0', 'Một số sản phẩm không còn trong giỏ hàng. Vui lòng tải lại giỏ hàng.');
        $this->assertSame(0, DB::table('orders')->count());
    }

    public function test_invalid_requests_get_vietnamese_messages(): void
    {
        $this->actingAs($this->buyer)->postJson('/api/customer/orders', [])->assertUnprocessable()
            ->assertJsonPath('errors.items.0', 'Vui lòng chọn sản phẩm để đặt hàng.')
            ->assertJsonPath('errors.addressId.0', 'Vui lòng chọn địa chỉ nhận hàng.');
        $errors = $this->postJson('/api/customer/checkout/preview', ['items' => ['x']])->assertUnprocessable()->json('errors');
        $this->assertSame(['Sản phẩm trong giỏ hàng không hợp lệ.'], $errors['items.0']);
        $this->postJson('/api/customer/checkout/preview', ['items' => [$this->items['ban']], 'coupons' => ['abc' => 'X']])
            ->assertUnprocessable()->assertJsonPath('errors.coupons.0', 'Cửa hàng áp dụng voucher không hợp lệ.');
    }

    public function test_guests_cannot_preview_or_order(): void
    {
        $this->app['auth']->forgetGuards();

        $this->postJson('/api/customer/checkout/preview', ['items' => [$this->items['ban']]])->assertUnauthorized();
        $this->postJson('/api/customer/orders', ['items' => [$this->items['ban']]])->assertUnauthorized();
    }

    public function test_orders_stay_after_the_account_is_deleted(): void
    {
        $this->place(['ban'])->assertCreated();

        $this->buyer->delete();

        $this->assertNull(DB::table('orders')->sole()->user_id);
        $this->assertSame(1, DB::table('suborders')->count());
    }
}
