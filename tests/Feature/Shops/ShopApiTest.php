<?php

namespace Tests\Feature\Shops;

use App\Enums\ShopStatus;
use App\Models\Shop;
use App\Models\User;
use App\Services\ShopService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\Feature\Shops\Concerns\CreatesImageUploads;
use Tests\TestCase;

/**
 * Kiểm thử 4 API cửa hàng qua HTTP, đúng định dạng JSON mà frontend React đang đọc.
 */
class ShopApiTest extends TestCase
{
    use CreatesImageUploads, RefreshDatabase;

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function validPayload(array $overrides = []): array
    {
        return array_merge([
            'shopName' => 'Cửa hàng Đồ Gỗ',
            'phone' => '0912345678',
            'email' => 'shop@example.com',
            'addressProvince' => 'Hà Nội',
            'addressWard' => 'Phường Hoàn Kiếm',
            'addressDetail' => 'Số 1 Lý Thái Tổ',
        ], $overrides);
    }

    private function userWithRole(string $role): User
    {
        $user = User::factory()->create();
        $user->assignRole($role);

        return $user;
    }

    public function test_guests_cannot_call_any_shop_endpoint()
    {
        $this->postJson('/api/customer/shop-registration', $this->validPayload())->assertUnauthorized();
        $this->postJson('/api/shop-owner/shop', $this->validPayload())->assertUnauthorized();
        $this->getJson('/api/shop-owner/shop/me')->assertUnauthorized();
        $this->putJson('/api/shop-owner/shop/me', $this->validPayload())->assertUnauthorized();
        $this->postJson('/api/shop-owner/shop/me/images', ['kind' => 'logo'])->assertUnauthorized();

        $this->assertDatabaseCount('shops', 0);
    }

    public function test_only_customers_can_register_a_shop()
    {
        $this->actingAs(User::factory()->create())
            ->postJson('/api/customer/shop-registration', $this->validPayload())
            ->assertForbidden();

        $this->assertDatabaseCount('shops', 0);
    }

    public function test_a_customer_without_the_shop_owner_role_cannot_use_shop_owner_endpoints()
    {
        $customer = $this->userWithRole('CUSTOMER');
        Shop::factory()->for($customer, 'owner')->create();

        $this->actingAs($customer)->getJson('/api/shop-owner/shop/me')->assertForbidden();
        $this->actingAs($customer)->putJson('/api/shop-owner/shop/me', $this->validPayload())->assertForbidden();
    }

    public function test_an_inactive_account_is_blocked()
    {
        $owner = $this->userWithRole('SHOP_OWNER');
        Shop::factory()->for($owner, 'owner')->create();
        $owner->forceFill(['status' => 'INACTIVE'])->save();

        $this->actingAs($owner)->getJson('/api/shop-owner/shop/me')->assertForbidden();
    }

    public function test_a_customer_can_register_a_shop_and_it_waits_for_approval()
    {
        $user = $this->userWithRole('CUSTOMER');

        $this->actingAs($user)
            ->postJson('/api/customer/shop-registration', $this->validPayload())
            ->assertCreated()
            ->assertJsonPath('success', true)
            ->assertJsonPath('message', 'Đăng ký mở cửa hàng thành công. Cửa hàng đang chờ xác nhận.')
            ->assertJsonPath('data.shop.shopName', 'Cửa hàng Đồ Gỗ')
            ->assertJsonPath('data.shop.slug', 'cua-hang-do-go')
            ->assertJsonPath('data.shop.status', 'PENDING')
            ->assertJsonPath('data.shop.address', 'Số 1 Lý Thái Tổ, Phường Hoàn Kiếm, Hà Nội');

        $this->assertDatabaseHas('shops', ['owner_user_id' => $user->id, 'status' => 'PENDING']);
    }

    public function test_registration_retries_when_the_selected_slug_is_taken(): void
    {
        $user = $this->userWithRole('CUSTOMER');
        $existing = Shop::factory()->create(['slug' => 'cua-hang-do-go']);
        $attempts = 0;

        Shop::creating(function (Shop $shop) use ($existing, &$attempts): void {
            if (++$attempts === 1) {
                // Mô phỏng slug đã chọn nhưng bị yêu cầu khác lấy trước lúc ghi.
                $shop->slug = $existing->slug;
            }
        });

        $this->actingAs($user)
            ->postJson('/api/customer/shop-registration', $this->validPayload())
            ->assertCreated()
            ->assertJsonPath('data.shop.slug', 'cua-hang-do-go-2');

        $this->assertSame(2, $attempts);
        $this->assertDatabaseCount('shops', 2);
    }

    public function test_registration_rejects_a_name_that_cannot_produce_a_slug(): void
    {
        $this->actingAs($this->userWithRole('CUSTOMER'))
            ->postJson('/api/customer/shop-registration', $this->validPayload(['shopName' => '!!!']))
            ->assertUnprocessable()
            ->assertJsonValidationErrors('shopName');
    }

    public function test_registering_a_second_shop_returns_a_readable_error()
    {
        $user = $this->userWithRole('CUSTOMER');
        Shop::factory()->for($user, 'owner')->create();

        $this->actingAs($user)
            ->postJson('/api/customer/shop-registration', $this->validPayload())
            ->assertUnprocessable()
            ->assertJsonPath('message', 'Mỗi tài khoản chỉ được sở hữu một cửa hàng.')
            ->assertJsonValidationErrors('shop');

        $this->assertDatabaseCount('shops', 1);
    }

    public function test_invalid_data_returns_the_vietnamese_validation_message()
    {
        $this->actingAs($this->userWithRole('CUSTOMER'))
            ->postJson('/api/customer/shop-registration', $this->validPayload(['phone' => '123']))
            ->assertUnprocessable()
            ->assertJsonPath('message', 'Số điện thoại cửa hàng phải gồm 10 chữ số và bắt đầu bằng 0.')
            ->assertJsonValidationErrors('phone');

        $this->assertDatabaseCount('shops', 0);
    }

    public function test_a_shop_owner_account_can_create_its_shop()
    {
        $this->actingAs($this->userWithRole('SHOP_OWNER'))
            ->postJson('/api/shop-owner/shop', $this->validPayload())
            ->assertCreated()
            ->assertJsonPath('message', 'Tạo cửa hàng thành công. Cửa hàng đang chờ xác nhận.')
            ->assertJsonPath('data.shopName', 'Cửa hàng Đồ Gỗ')
            ->assertJsonPath('data.status', 'PENDING');
    }

    public function test_the_owner_only_ever_sees_their_own_shop()
    {
        $owner = $this->userWithRole('SHOP_OWNER');
        $shop = Shop::factory()->for($owner, 'owner')->create(['shop_name' => 'Shop của tôi']);
        Shop::factory()->create(['shop_name' => 'Shop người khác']);

        $this->actingAs($owner)
            ->getJson('/api/shop-owner/shop/me')
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('message', 'Lấy thông tin cửa hàng thành công.')
            ->assertJsonPath('data.id', (string) $shop->id)
            ->assertJsonPath('data.shopName', 'Shop của tôi');
    }

    public function test_an_account_without_a_shop_gets_404()
    {
        $this->actingAs($this->userWithRole('SHOP_OWNER'))
            ->getJson('/api/shop-owner/shop/me')
            ->assertNotFound()
            ->assertJsonPath('message', 'Tài khoản chưa có cửa hàng.');
    }

    public function test_the_owner_can_update_the_profile_but_not_slug_status_or_images()
    {
        $owner = $this->userWithRole('SHOP_OWNER');
        $shop = Shop::factory()->for($owner, 'owner')->active()->create([
            'slug' => 'shop-cu',
            'logo_url' => '/storage/shops/1/logo-new.png',
        ]);

        $this->actingAs($owner)
            ->putJson('/api/shop-owner/shop/me', $this->validPayload([
                'shopName' => 'Tên mới',
                'logoUrl' => '/storage/shops/1/logo-old.png',
            ]))
            ->assertOk()
            ->assertJsonPath('message', 'Cập nhật thông tin cửa hàng thành công.')
            ->assertJsonPath('data.shopName', 'Tên mới')
            ->assertJsonPath('data.slug', 'shop-cu')
            ->assertJsonPath('data.status', 'ACTIVE')
            ->assertJsonPath('data.logoUrl', '/storage/shops/1/logo-new.png');

        $this->assertSame(ShopStatus::Active, $shop->fresh()?->status);
    }

    public function test_the_owner_can_update_contact_details_of_a_shop_with_a_legacy_name(): void
    {
        $owner = $this->userWithRole('SHOP_OWNER');
        $shop = Shop::factory()->for($owner, 'owner')->active()->create([
            'shop_name' => '!!!',
            'slug' => 'shop',
        ]);

        $this->actingAs($owner)
            ->putJson('/api/shop-owner/shop/me', $this->validPayload([
                'shopName' => '!!!',
                'phone' => '0987654321',
            ]))
            ->assertOk()
            ->assertJsonPath('data.shopName', '!!!')
            ->assertJsonPath('data.slug', 'shop');

        $this->assertDatabaseHas('shops', ['id' => $shop->id, 'phone' => '0987654321']);
    }

    public function test_the_owner_can_upload_a_logo()
    {
        Storage::fake(ShopService::IMAGE_DISK);
        $owner = $this->userWithRole('SHOP_OWNER');
        $shop = Shop::factory()->for($owner, 'owner')->create();

        $response = $this->actingAs($owner)
            ->post('/api/shop-owner/shop/me/images', ['file' => $this->png(), 'kind' => 'logo'], ['Accept' => 'application/json'])
            ->assertOk()
            ->assertJsonPath('message', 'Tải ảnh cửa hàng thành công.');

        $logoUrl = (string) $response->json('data.logoUrl');
        $this->assertStringStartsWith("/storage/shops/{$shop->id}/logo-", $logoUrl);
        Storage::disk(ShopService::IMAGE_DISK)->assertExists(substr($logoUrl, strlen('/storage/')));
    }

    public function test_uploading_a_file_that_is_not_an_image_is_rejected()
    {
        Storage::fake(ShopService::IMAGE_DISK);
        $owner = $this->userWithRole('SHOP_OWNER');
        Shop::factory()->for($owner, 'owner')->create();

        $this->actingAs($owner)
            ->post(
                '/api/shop-owner/shop/me/images',
                ['file' => $this->uploaded('logo.png', 'không phải ảnh'), 'kind' => 'logo'],
                ['Accept' => 'application/json'],
            )
            ->assertUnprocessable()
            ->assertJsonPath('message', 'Chỉ chấp nhận file ảnh JPG, PNG, GIF hoặc WEBP.');

        $this->assertSame([], Storage::disk(ShopService::IMAGE_DISK)->allFiles());
    }

    public function test_an_image_over_the_server_upload_limit_gets_a_clear_message()
    {
        $owner = $this->userWithRole('SHOP_OWNER');
        Shop::factory()->for($owner, 'owner')->create();

        // PHP tự từ chối file vượt upload_max_filesize: request chỉ còn mã lỗi, không có nội dung file.
        $rejected = new UploadedFile('', 'logo.png', null, UPLOAD_ERR_INI_SIZE, true);

        $this->actingAs($owner)
            ->post('/api/shop-owner/shop/me/images', ['file' => $rejected, 'kind' => 'logo'], ['Accept' => 'application/json'])
            ->assertUnprocessable()
            ->assertJsonPath('errors.file.0', 'Không tải được ảnh lên. Ảnh có thể vượt giới hạn của máy chủ, vui lòng chọn ảnh nhỏ hơn.');
    }
}
