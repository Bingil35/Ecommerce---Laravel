<?php

namespace App\Services;

use App\Enums\ShopStatus;
use App\Models\Shop;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use Throwable;

/**
 * Nghiệp vụ đăng ký và cập nhật hồ sơ cửa hàng (SCRUM-106 / SCRUM-107).
 * Quy tắc chuyển từ ShopService của bản Spring.
 *
 * @phpstan-type ShopData array{shop_name: string, phone?: string|null, email?: string|null, address?: string|null, address_province?: string|null, address_ward?: string|null, address_detail?: string|null, logo_url?: string|null, banner_url?: string|null}
 */
class ShopService
{
    /** Disk lưu ảnh cửa hàng; file được phục vụ qua /storage sau khi chạy php artisan storage:link. */
    public const IMAGE_DISK = 'public';

    /** Tiền tố đường dẫn công khai của ảnh do hệ thống lưu (dùng để biết ảnh cũ nào được phép xóa). */
    private const IMAGE_URL_PREFIX = '/storage/shops/';

    /**
     * Tạo cửa hàng mới ở trạng thái chờ duyệt cho tài khoản.
     *
     * @param  ShopData  $data
     *
     * @throws ValidationException khi tài khoản đã có cửa hàng hoặc tên không tạo được slug
     */
    public function register(User $owner, array $data): Shop
    {
        return DB::transaction(function () use ($owner, $data): Shop {
            // Khóa dòng user để hai request đăng ký cùng lúc không tạo ra hai cửa hàng.
            User::query()->whereKey($owner->getKey())->lockForUpdate()->first();

            if (Shop::query()->where('owner_user_id', $owner->getKey())->exists()) {
                throw ValidationException::withMessages([
                    'shop' => 'Mỗi tài khoản chỉ được sở hữu một cửa hàng.',
                ]);
            }

            $shop = new Shop($this->profileAttributes($owner, $data));
            $shop->slug = $this->uniqueSlug($data['shop_name']);
            $shop->status = ShopStatus::Pending;
            $shop->owner()->associate($owner);
            $shop->save();

            return $shop;
        });
    }

    /**
     * Cập nhật hồ sơ cửa hàng. Không đổi slug (giữ nguyên đường dẫn công khai) và không đổi trạng thái.
     *
     * Logo/ảnh bìa chỉ đổi qua updateImage(): form "Thông tin shop" của frontend gửi kèm logoUrl cũ,
     * nếu nhận trường này thì lưu form sau khi vừa đổi ảnh sẽ trỏ ngược về file ảnh đã bị xóa.
     *
     * @param  ShopData  $data
     */
    public function update(Shop $shop, array $data): Shop
    {
        unset($data['logo_url'], $data['banner_url']);

        $shop->fill($this->profileAttributes($shop->owner, $data));
        $shop->save();

        return $shop;
    }

    /**
     * Lưu logo hoặc ảnh bìa mới cho cửa hàng và xóa ảnh cũ do hệ thống lưu trước đó.
     * File đã được UploadShopImageRequest kiểm tra loại (theo nội dung) và dung lượng.
     *
     * @param  'logo'|'banner'  $kind
     */
    public function updateImage(Shop $shop, string $kind, UploadedFile $file): Shop
    {
        $column = $kind === 'banner' ? 'banner_url' : 'logo_url';
        $previousUrl = $shop->{$column};

        $extension = $file->guessExtension() ?? 'jpg';
        $path = $file->storeAs(
            'shops/'.$shop->id,
            $kind.'-'.Str::uuid()->toString().'.'.$extension,
            self::IMAGE_DISK,
        );

        if ($path === false) {
            throw new RuntimeException('Không lưu được ảnh cửa hàng.');
        }

        try {
            $shop->{$column} = '/storage/'.$path;
            $shop->save();
        } catch (Throwable $e) {
            Storage::disk(self::IMAGE_DISK)->delete($path);

            throw $e;
        }

        if (is_string($previousUrl) && str_starts_with($previousUrl, self::IMAGE_URL_PREFIX)) {
            Storage::disk(self::IMAGE_DISK)->delete(Str::after($previousUrl, '/storage/'));
        }

        return $shop;
    }

    /**
     * Sinh slug không trùng từ tên cửa hàng: "ten-shop", "ten-shop-2", "ten-shop-3"...
     *
     * @throws ValidationException khi tên không có ký tự chữ/số nào
     */
    public function uniqueSlug(string $name): string
    {
        if (Str::slug($name) === '') {
            throw ValidationException::withMessages([
                'shopName' => 'Tên cửa hàng không hợp lệ.',
            ]);
        }

        return Shop::uniqueSlugFor($name);
    }

    /**
     * Chuẩn hóa các trường hồ sơ:
     * - email để trống thì lấy email của chủ tài khoản;
     * - nếu có tỉnh/xã/địa chỉ chi tiết thì ghép thành địa chỉ đầy đủ "chi tiết, xã, tỉnh";
     * - logo/banner chỉ thay khi dữ liệu gửi lên có trường đó.
     *
     * @param  ShopData  $data
     * @return array<string, string|null>
     */
    private function profileAttributes(User $owner, array $data): array
    {
        $province = $this->clean($data['address_province'] ?? null);
        $ward = $this->clean($data['address_ward'] ?? null);
        $detail = $this->clean($data['address_detail'] ?? null);

        if ($province !== null || $ward !== null || $detail !== null) {
            $address = implode(', ', array_filter([$detail, $ward, $province]));
        } else {
            $address = $this->clean($data['address'] ?? null);
        }

        $attributes = [
            'shop_name' => trim($data['shop_name']),
            'phone' => $this->clean($data['phone'] ?? null),
            'email' => $this->clean($data['email'] ?? null) ?? $owner->email,
            'address' => $address,
            'address_province' => $province,
            'address_ward' => $ward,
            'address_detail' => $detail,
        ];

        if (array_key_exists('logo_url', $data)) {
            $attributes['logo_url'] = $this->clean($data['logo_url']);
        }

        if (array_key_exists('banner_url', $data)) {
            $attributes['banner_url'] = $this->clean($data['banner_url']);
        }

        return $attributes;
    }

    private function clean(?string $value): ?string
    {
        if ($value === null) {
            return null;
        }

        $value = trim($value);

        return $value === '' ? null : $value;
    }
}
