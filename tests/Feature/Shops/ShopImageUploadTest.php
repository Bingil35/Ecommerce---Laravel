<?php

namespace Tests\Feature\Shops;

use App\Http\Requests\Shop\UploadShopImageRequest;
use App\Models\Shop;
use App\Services\ShopService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
use Tests\Feature\Shops\Concerns\CreatesImageUploads;
use Tests\TestCase;

class ShopImageUploadTest extends TestCase
{
    use CreatesImageUploads, RefreshDatabase;

    /**
     * @param  array<string, mixed>  $input
     * @return array<string, list<string>>
     */
    private function errorsFor(array $input): array
    {
        $request = new UploadShopImageRequest;

        return Validator::make($input, $request->rules(), $request->messages())->errors()->toArray();
    }

    public function test_a_real_png_logo_is_accepted()
    {
        $this->assertSame([], $this->errorsFor(['file' => $this->png(), 'kind' => 'logo']));
        $this->assertSame([], $this->errorsFor(['file' => $this->png('cover.png'), 'kind' => 'banner']));
    }

    public function test_file_type_is_checked_by_content_not_by_file_name()
    {
        $message = 'Chỉ chấp nhận file ảnh JPG, PNG, GIF hoặc WEBP.';

        $textRenamedToPng = $this->uploaded('logo.png', 'đây không phải ảnh');
        $this->assertSame([$message], $this->errorsFor(['file' => $textRenamedToPng, 'kind' => 'logo'])['file']);

        $svgRenamedToPng = $this->uploaded(
            'logo.png',
            '<svg xmlns="http://www.w3.org/2000/svg"><script>alert(1)</script></svg>'
        );
        $this->assertSame([$message], $this->errorsFor(['file' => $svgRenamedToPng, 'kind' => 'logo'])['file']);

        $pngNamedAsText = $this->png('logo.txt');
        $this->assertArrayNotHasKey('file', $this->errorsFor(['file' => $pngNamedAsText, 'kind' => 'logo']));
    }

    public function test_images_larger_than_five_megabytes_are_rejected()
    {
        $big = UploadedFile::fake()->create('big.png', UploadShopImageRequest::MAX_KILOBYTES + 1, 'image/png');

        $this->assertSame(['Ảnh cửa hàng tối đa 5 MB.'], $this->errorsFor(['file' => $big, 'kind' => 'logo'])['file']);
    }

    public function test_file_and_a_known_kind_are_required()
    {
        $this->assertSame(['File không được để trống.'], $this->errorsFor(['kind' => 'logo'])['file']);
        $this->assertSame(
            ['Loại ảnh cửa hàng không hợp lệ.'],
            $this->errorsFor(['file' => $this->png(), 'kind' => 'avatar'])['kind']
        );
    }

    public function test_uploading_a_logo_stores_the_file_and_saves_its_public_path()
    {
        Storage::fake(ShopService::IMAGE_DISK);
        $shop = Shop::factory()->create();

        (new ShopService)->updateImage($shop, 'logo', $this->png());

        $shop->refresh();
        $this->assertNotNull($shop->logo_url);
        $this->assertMatchesRegularExpression("#^/storage/shops/{$shop->id}/logo-[0-9a-f-]{36}\\.png$#", $shop->logo_url);
        Storage::disk(ShopService::IMAGE_DISK)->assertExists(substr($shop->logo_url, strlen('/storage/')));
        $this->assertNull($shop->banner_url);
    }

    public function test_replacing_an_image_deletes_the_previous_stored_file_only()
    {
        Storage::fake(ShopService::IMAGE_DISK);
        $disk = Storage::disk(ShopService::IMAGE_DISK);
        $shop = Shop::factory()->create();
        $service = new ShopService;

        $service->updateImage($shop, 'banner', $this->png('old.png'));
        $oldPath = substr((string) $shop->banner_url, strlen('/storage/'));
        $disk->assertExists($oldPath);

        $service->updateImage($shop, 'banner', $this->png('new.png'));

        $disk->assertMissing($oldPath);
        $disk->assertExists(substr((string) $shop->fresh()?->banner_url, strlen('/storage/')));
    }

    public function test_images_not_stored_by_the_shop_upload_are_never_deleted()
    {
        Storage::fake(ShopService::IMAGE_DISK);
        $disk = Storage::disk(ShopService::IMAGE_DISK);
        $disk->put('other/keep.png', 'x');
        $shop = Shop::factory()->create([
            'logo_url' => '/storage/other/keep.png',
            'banner_url' => 'https://cdn.example.com/banner.png',
        ]);
        $service = new ShopService;

        $service->updateImage($shop, 'logo', $this->png());
        $service->updateImage($shop, 'banner', $this->png('cover.png'));

        $disk->assertExists('other/keep.png');
        $this->assertStringStartsWith("/storage/shops/{$shop->id}/banner-", (string) $shop->fresh()?->banner_url);
    }
}
