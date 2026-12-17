<?php

namespace Tests\Feature\Shops;

use App\Http\Requests\Shop\SaveShopRequest;
use Illuminate\Routing\Redirector;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class SaveShopRequestTest extends TestCase
{
    /**
     * @param  array<string, mixed>  $input
     * @return array<string, list<string>>
     */
    private function errorsFor(array $input): array
    {
        $request = SaveShopRequest::create('/api/customer/shop-registration', 'POST', $input);

        return Validator::make($input, $request->rules(), $request->messages())->errors()->toArray();
    }

    /**
     * @param  array<string, mixed>  $input
     */
    private function resolvedRequest(array $input): SaveShopRequest
    {
        $request = SaveShopRequest::create('/shops', 'POST', $input);
        $request->setContainer($this->app)->setRedirector($this->app->make(Redirector::class));
        $request->validateResolved();

        return $request;
    }

    public function test_a_shop_name_alone_is_valid()
    {
        $this->assertSame([], $this->errorsFor(['shopName' => 'Shop A']));
    }

    public function test_shop_name_is_required_and_must_contain_letters_or_digits()
    {
        $this->assertSame(['Tên cửa hàng là bắt buộc.'], $this->errorsFor([])['shopName']);
        $this->assertSame(['Tên cửa hàng không hợp lệ.'], $this->errorsFor(['shopName' => '!!!'])['shopName']);
        $this->assertSame(['Tên cửa hàng tối đa 255 ký tự.'], $this->errorsFor(['shopName' => str_repeat('a', 256)])['shopName']);
    }

    public function test_phone_must_have_ten_digits_starting_with_zero()
    {
        $message = 'Số điện thoại cửa hàng phải gồm 10 chữ số và bắt đầu bằng 0.';

        $this->assertSame([$message], $this->errorsFor(['shopName' => 'A', 'phone' => '091234567'])['phone']);
        $this->assertSame([$message], $this->errorsFor(['shopName' => 'A', 'phone' => '1912345678'])['phone']);
        $this->assertSame([$message], $this->errorsFor(['shopName' => 'A', 'phone' => '09123456ab'])['phone']);
        $this->assertArrayNotHasKey('phone', $this->errorsFor(['shopName' => 'A', 'phone' => '0912345678']));
    }

    public function test_email_must_be_valid_when_present()
    {
        $this->assertSame(['Email cửa hàng không hợp lệ.'], $this->errorsFor(['shopName' => 'A', 'email' => 'abc'])['email']);
        $this->assertArrayNotHasKey('email', $this->errorsFor(['shopName' => 'A', 'email' => 'shop@example.com']));
    }

    public function test_province_and_ward_must_be_chosen_together()
    {
        $message = 'Vui lòng chọn đầy đủ tỉnh/thành phố và xã/phường.';

        $this->assertSame([$message], $this->errorsFor(['shopName' => 'A', 'addressProvince' => 'Hà Nội'])['addressWard']);
        $this->assertSame([$message], $this->errorsFor(['shopName' => 'A', 'addressWard' => 'Phường 1'])['addressProvince']);

        $detailOnly = $this->errorsFor(['shopName' => 'A', 'addressDetail' => 'Số 1']);
        $this->assertSame([$message], $detailOnly['addressProvince']);
        $this->assertSame([$message], $detailOnly['addressWard']);

        $this->assertSame([], $this->errorsFor([
            'shopName' => 'A',
            'addressProvince' => 'Hà Nội',
            'addressWard' => 'Phường 1',
        ]));
    }

    public function test_shop_data_maps_fields_to_columns_and_never_takes_image_urls()
    {
        $data = $this->resolvedRequest([
            'shopName' => 'Shop A',
            'phone' => '0912345678',
            'addressProvince' => 'Hà Nội',
            'addressWard' => 'Phường 1',
        ])->shopData();

        $this->assertSame('Shop A', $data['shop_name']);
        $this->assertSame('0912345678', $data['phone']);
        $this->assertSame('Hà Nội', $data['address_province']);
        $this->assertSame('Phường 1', $data['address_ward']);
        $this->assertNull($data['email']);
        $this->assertArrayNotHasKey('logo_url', $data);
        $this->assertArrayNotHasKey('banner_url', $data);

        $withImages = $this->resolvedRequest([
            'shopName' => 'Shop A',
            'logoUrl' => '/storage/shops/another-shop/logo.png',
            'bannerUrl' => 'https://example.com/banner.png',
        ])->shopData();
        $this->assertArrayNotHasKey('logo_url', $withImages);
        $this->assertArrayNotHasKey('banner_url', $withImages);
    }

    public function test_invalid_input_throws_a_validation_exception_when_resolved()
    {
        $this->expectException(ValidationException::class);

        $this->resolvedRequest(['phone' => '123']);
    }
}
