<?php

namespace Tests\Feature\Shops;

use App\Enums\ShopStatus;
use App\Models\Shop;
use App\Models\User;
use App\Services\ShopService;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

class ShopServiceTest extends TestCase
{
    use RefreshDatabase;

    private ShopService $service;

    protected function setUp(): void
    {
        parent::setUp();

        $this->service = new ShopService;
    }

    public function test_register_creates_a_pending_shop_with_slug_and_defaults()
    {
        $owner = User::factory()->create(['email' => 'owner@example.com']);

        $shop = $this->service->register($owner, [
            'shop_name' => '  Cửa hàng Đồ Gỗ  ',
            'phone' => '0912345678',
            'email' => null,
            'address_province' => 'Hà Nội',
            'address_ward' => 'Phường Hoàn Kiếm',
            'address_detail' => 'Số 1 Lý Thái Tổ',
        ]);

        $this->assertSame(ShopStatus::Pending, $shop->status);
        $this->assertSame('Cửa hàng Đồ Gỗ', $shop->shop_name);
        $this->assertSame('cua-hang-do-go', $shop->slug);
        $this->assertSame('owner@example.com', $shop->email);
        $this->assertSame('Số 1 Lý Thái Tổ, Phường Hoàn Kiếm, Hà Nội', $shop->address);
        $this->assertTrue($shop->owner->is($owner));
        $this->assertTrue($owner->fresh()?->shop?->is($shop));
        $this->assertDatabaseHas('shops', [
            'owner_user_id' => $owner->id,
            'slug' => 'cua-hang-do-go',
            'status' => 'PENDING',
            'rating_count' => 0,
            'followers_count' => 0,
        ]);
    }

    public function test_slug_gets_a_numeric_suffix_when_it_is_taken()
    {
        $slugs = collect(range(1, 3))->map(
            fn () => $this->service->register(User::factory()->create(), ['shop_name' => 'Shop A'])->slug
        );

        $this->assertSame(['shop-a', 'shop-a-2', 'shop-a-3'], $slugs->all());
    }

    public function test_an_account_cannot_register_a_second_shop()
    {
        $owner = User::factory()->create();
        $this->service->register($owner, ['shop_name' => 'Shop đầu tiên']);

        try {
            $this->service->register($owner, ['shop_name' => 'Shop thứ hai']);
            $this->fail('Expected a ValidationException for the second shop.');
        } catch (ValidationException $e) {
            $this->assertSame('Mỗi tài khoản chỉ được sở hữu một cửa hàng.', $e->getMessage());
        }

        $this->assertSame(1, Shop::query()->where('owner_user_id', $owner->id)->count());
    }

    public function test_the_database_also_rejects_a_second_shop_for_the_same_owner()
    {
        $owner = User::factory()->create();
        Shop::factory()->for($owner, 'owner')->create();

        $this->expectException(UniqueConstraintViolationException::class);

        Shop::factory()->for($owner, 'owner')->create();
    }

    public function test_a_name_without_letters_or_digits_is_rejected()
    {
        $this->expectException(ValidationException::class);

        $this->service->uniqueSlug('!!! ???');
    }

    public function test_a_shop_created_without_the_service_still_gets_a_unique_slug()
    {
        $first = Shop::create(['owner_user_id' => User::factory()->create()->id, 'shop_name' => 'Owner shop']);
        $second = Shop::create(['owner_user_id' => User::factory()->create()->id, 'shop_name' => 'Owner shop']);
        $symbols = Shop::create(['owner_user_id' => User::factory()->create()->id, 'shop_name' => '!!!']);

        $this->assertSame('owner-shop', $first->slug);
        $this->assertSame('owner-shop-2', $second->slug);
        $this->assertSame('shop', $symbols->slug);
        $this->assertSame('PENDING', $first->fresh()?->status->value);
    }

    public function test_address_falls_back_to_free_text_when_province_and_ward_are_missing()
    {
        $shop = $this->service->register(User::factory()->create(), [
            'shop_name' => 'Shop Online',
            'address' => '  Chỉ bán online  ',
        ]);

        $this->assertSame('Chỉ bán online', $shop->address);
        $this->assertNull($shop->address_province);
        $this->assertNull($shop->address_ward);
        $this->assertNull($shop->address_detail);
    }

    public function test_update_changes_the_profile_but_keeps_slug_and_status()
    {
        $owner = User::factory()->create(['email' => 'owner@example.com']);
        $shop = Shop::factory()->for($owner, 'owner')->active()->create([
            'shop_name' => 'Tên cũ',
            'slug' => 'ten-cu',
            'email' => 'shop@example.com',
        ]);

        $this->service->update($shop, [
            'shop_name' => 'Tên mới',
            'phone' => '0987654321',
            'email' => '',
            'address_province' => 'Đà Nẵng',
            'address_ward' => 'Phường Hải Châu',
            'address_detail' => null,
        ]);

        $shop->refresh();
        $this->assertSame('Tên mới', $shop->shop_name);
        $this->assertSame('ten-cu', $shop->slug);
        $this->assertSame(ShopStatus::Active, $shop->status);
        $this->assertSame('0987654321', $shop->phone);
        $this->assertSame('owner@example.com', $shop->email);
        $this->assertSame('Phường Hải Châu, Đà Nẵng', $shop->address);
    }

    public function test_update_never_changes_images()
    {
        $shop = Shop::factory()->create([
            'logo_url' => '/storage/shops/1/logo-new.png',
            'banner_url' => '/storage/shops/1/banner.png',
        ]);

        // Form cũ của frontend gửi kèm logoUrl đã lỗi thời và bannerUrl rỗng.
        $this->service->update($shop, [
            'shop_name' => 'Lưu form',
            'logo_url' => '/storage/shops/1/logo-old.png',
            'banner_url' => null,
        ]);

        $shop->refresh();
        $this->assertSame('Lưu form', $shop->shop_name);
        $this->assertSame('/storage/shops/1/logo-new.png', $shop->logo_url);
        $this->assertSame('/storage/shops/1/banner.png', $shop->banner_url);
    }

    public function test_a_stale_profile_update_cannot_restore_contact_details_after_account_deletion(): void
    {
        $owner = User::factory()->create();
        $shop = Shop::factory()->for($owner, 'owner')->active()->create();
        $shop->load('owner');

        $this->actingAs($owner)->delete(route('profile.destroy'), ['password' => 'password'])
            ->assertRedirect(route('home'));

        try {
            $this->service->update($shop, [
                'shop_name' => 'Stale update',
                'phone' => '0987654321',
            ]);
            $this->fail('A stale update must be rejected.');
        } catch (HttpException $exception) {
            $this->assertSame(403, $exception->getStatusCode());
        }

        $this->assertDatabaseHas('shops', [
            'id' => $shop->id,
            'shop_name' => $shop->shop_name,
            'owner_user_id' => null,
            'status' => ShopStatus::Closed->value,
            'email' => null,
            'phone' => null,
        ]);
    }

    public function test_register_ignores_image_urls_given_by_the_client()
    {
        $shop = $this->service->register(User::factory()->create(), [
            'shop_name' => 'Shop có logo',
            'logo_url' => '/storage/shops/another-shop/logo.png',
            'banner_url' => 'https://example.com/banner.png',
        ]);

        $this->assertNull($shop->fresh()?->logo_url);
        $this->assertNull($shop->fresh()?->banner_url);
    }

    public function test_slugs_never_exceed_the_column_length_even_with_a_suffix()
    {
        $longName = str_repeat('a', 255);

        $slugs = collect(range(1, 3))->map(
            fn () => $this->service->register(User::factory()->create(), ['shop_name' => $longName])->slug
        );

        $this->assertSame(str_repeat('a', 255), $slugs[0]);
        $this->assertSame(str_repeat('a', 253).'-2', $slugs[1]);
        $this->assertSame(str_repeat('a', 253).'-3', $slugs[2]);
        $slugs->each(fn (string $slug) => $this->assertLessThanOrEqual(Shop::SLUG_MAX_LENGTH, strlen($slug)));
    }

    public function test_a_name_whose_slug_grows_longer_than_the_name_is_cut_to_the_column_length()
    {
        // "Æ" thành "ae": tên 200 ký tự cho slug 400 ký tự nếu không cắt.
        $shop = $this->service->register(User::factory()->create(), ['shop_name' => str_repeat('Æ', 200)]);

        $this->assertSame(Shop::SLUG_MAX_LENGTH, strlen($shop->slug));
    }

    public function test_cut_slugs_do_not_end_with_a_dash_before_the_suffix()
    {
        // Phần gốc sau khi cắt kết thúc bằng "-" thì phải bỏ dấu này trước khi thêm "-2".
        // Tên đúng 255 ký tự (tối đa của cột); "Æ" thành "ae" nên slug dài hơn tên 1 ký tự.
        $name = 'Æ'.str_repeat('a', 250).' bcd';
        $first = $this->service->register(User::factory()->create(), ['shop_name' => $name])->slug;
        $second = $this->service->register(User::factory()->create(), ['shop_name' => $name])->slug;

        $this->assertSame('ae'.str_repeat('a', 250).'-bc', $first);
        $this->assertSame('ae'.str_repeat('a', 250).'-2', $second);
    }
}
