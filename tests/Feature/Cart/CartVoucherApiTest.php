<?php

namespace Tests\Feature\Cart;

use App\Models\Shop;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Feature\Cart\Concerns\BuildsCart;
use Tests\TestCase;

/**
 * Voucher khả dụng và kiểm tra mã với giỏ hiện tại (SCRUM-91, SCRUM-93). Chỉ tính thử, không trừ lượt dùng.
 */
class CartVoucherApiTest extends TestCase
{
    use BuildsCart;
    use RefreshDatabase;

    private Shop $shop;

    private User $buyer;

    protected function setUp(): void
    {
        parent::setUp();
        $this->shop = $this->openShop(['shop_name' => 'Shop Gỗ']);
        $this->buyer = $this->customer();
        // Giỏ có 250.000₫ hàng của shop.
        $this->addToCart($this->buyer, $this->sellable($this->shop, 'ban', '125000'), 2)->assertCreated();
    }

    private function check(string $code, ?string $shop = null): TestResponse
    {
        return $this->actingAs($this->buyer)->postJson('/api/customer/coupons/validate', ['shopId' => $shop ?? $this->shop->id, 'code' => $code]);
    }

    public function test_restricted_customers_cannot_validate_or_list_codes_until_released(): void
    {
        $this->coupon($this->shop, 'SALE10');
        $admin = User::factory()->create();
        $admin->assignRole('ADMIN');
        $this->actingAs($admin)->postJson('/api/admin/coupon-restrictions', ['email' => $this->buyer->email, 'reason' => 'Abuse'])->assertOk();
        $this->buyer->refresh();
        $this->check('SALE10')->assertUnprocessable()->assertJsonValidationErrors('code');
        $this->getJson('/api/customer/coupons')->assertOk()->assertJsonCount(0, 'data');
        $this->actingAs($admin)->putJson('/api/admin/coupon-restrictions/'.$this->buyer->id.'/release')->assertOk();
        $this->buyer->refresh();
        $this->check('SALE10')->assertOk();
    }

    public function test_a_valid_code_returns_the_discount_without_using_it(): void
    {
        $coupon = $this->coupon($this->shop, 'GIAM10', ['discount_type' => 'PERCENTAGE', 'discount_value' => 10, 'maximum_discount' => '20000']);

        $this->check(' giam10 ')->assertOk()->assertJsonPath('message', 'Voucher áp dụng được.')->assertJsonPath('data', [
            'couponId' => $coupon->id, 'code' => 'GIAM10', 'shopId' => $this->shop->id,
            'subtotal' => '250000.00', 'discountAmount' => '20000.00', 'total' => '230000.00',
        ]);
        $this->assertSame(0, $coupon->fresh()?->used_count);
        $this->assertSame(0, DB::table('couponredemtions')->count());
    }

    /** @return array<string, array{0: array<string, mixed>, 1: string}> */
    public static function unusable(): array
    {
        $generic = 'Voucher không khả dụng: kiểm tra trạng thái, thời hạn, đơn tối thiểu và hạn mức.';

        return [
            'đã tắt' => [['status' => 'INACTIVE'], $generic],
            'hết hạn' => [['end_at' => now('UTC')->subMinute()], $generic],
            'chưa bắt đầu' => [['start_at' => now('UTC')->addDay()], $generic],
            'hết lượt' => [['usage_limit' => 3, 'used_count' => 3], $generic],
            'chưa đủ đơn tối thiểu' => [['minimum_order' => '300000'], 'Mua thêm 50.000₫ để dùng mã này.'],
        ];
    }

    /** @param array<string, mixed> $attributes */
    #[DataProvider('unusable')]
    public function test_codes_that_cannot_be_used_explain_why(array $attributes, string $message): void
    {
        $this->coupon($this->shop, 'KHONGDUOC', $attributes);

        $this->check('KHONGDUOC')->assertUnprocessable()->assertJsonPath('errors.code.0', $message);
    }

    public function test_codes_of_another_shop_or_unknown_codes_are_rejected(): void
    {
        $other = $this->openShop();
        $this->coupon($other, 'SHOPKHAC');
        $this->coupon($this->shop, 'CUASHOP');

        $wrong = 'Mã voucher không tồn tại hoặc không áp dụng cho cửa hàng này.';
        $this->check('SHOPKHAC')->assertUnprocessable()->assertJsonPath('errors.code.0', $wrong);
        $this->check('KHONGCO')->assertUnprocessable()->assertJsonPath('errors.code.0', $wrong);
        // Mã đúng shop nhưng giỏ chưa có hàng của shop kia.
        $this->check('SHOPKHAC', $other->id)->assertUnprocessable()
            ->assertJsonPath('errors.code.0', 'Giỏ hàng chưa có sản phẩm mua được của cửa hàng này.');
        $this->check('', null)->assertUnprocessable()->assertJsonPath('errors.code.0', 'Vui lòng nhập mã voucher.');
    }

    public function test_only_lines_that_can_be_bought_count_towards_the_voucher(): void
    {
        $stopped = $this->sellable($this->shop, 'ngung-ban', '500000');
        $this->addToCart($this->buyer, $stopped)->assertCreated();
        DB::table('product_variants')->where('id', $stopped)->update(['status' => 'INACTIVE']);
        $this->coupon($this->shop, 'DON300', ['minimum_order' => '300000']);

        $this->check('DON300')->assertUnprocessable()->assertJsonPath('errors.code.0', 'Mua thêm 50.000₫ để dùng mã này.');
    }

    public function test_available_vouchers_of_shops_in_the_cart_come_with_an_estimate(): void
    {
        $this->coupon($this->shop, 'GIAM5K', ['discount_value' => 5000]);
        $this->coupon($this->shop, 'GIAM20K', ['discount_value' => 20000]);
        $this->coupon($this->shop, 'DON300', ['minimum_order' => '300000']);
        $this->coupon($this->shop, 'TAT', ['status' => 'INACTIVE']);
        $this->coupon($this->shop, 'HETHAN', ['end_at' => now()->subDay()]);
        $this->coupon($this->openShop(), 'SHOPKHAC');
        $this->coupon(Shop::factory()->closed()->create(), 'SHOPDONG');

        $data = $this->actingAs($this->buyer)->getJson('/api/customer/coupons')->assertOk()->json('data');

        $this->assertSame([['GIAM20K', true, '20000.00', null], ['GIAM5K', true, '5000.00', null], ['DON300', false, null, 'Mua thêm 50.000₫ để dùng mã này.']],
            array_map(fn (array $v) => [$v['code'], $v['eligible'], $v['estimatedDiscount'], $v['reason']], $data));
        $this->assertSame(['Shop Gỗ', $this->shop->id], [$data[0]['shopName'], $data[0]['shopId']]);
    }

    public function test_vouchers_of_a_shop_not_in_the_cart_can_be_listed_by_shop(): void
    {
        $other = $this->openShop();
        $this->coupon($other, 'SHOPKHAC');

        $this->actingAs($this->buyer)->getJson("/api/customer/coupons?shopId={$other->id}")->assertOk()
            ->assertJsonPath('data.0.code', 'SHOPKHAC')
            ->assertJsonPath('data.0.eligible', false)
            ->assertJsonPath('data.0.reason', 'Thêm sản phẩm của cửa hàng vào giỏ để dùng mã này.');
        $this->getJson('/api/customer/coupons?shopId=abc')->assertUnprocessable()->assertJsonPath('errors.shopId.0', 'Cửa hàng không hợp lệ.');
    }

    public function test_guests_cannot_list_or_check_vouchers(): void
    {
        $this->app['auth']->forgetGuards();

        $this->getJson('/api/customer/coupons')->assertUnauthorized();
        $this->postJson('/api/customer/coupons/validate', ['shopId' => $this->shop->id, 'code' => 'X'])->assertUnauthorized();
    }
}
