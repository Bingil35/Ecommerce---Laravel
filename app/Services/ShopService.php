<?php

namespace App\Services;

use App\Enums\ShopStatus;
use App\Models\Shop;
use App\Models\User;
use Illuminate\Database\UniqueConstraintViolationException;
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
 * Logo và ảnh bìa chỉ được đặt qua updateImage() (file do hệ thống lưu), không nhận URL ảnh từ người dùng.
 *
 * @phpstan-type ShopData array{shop_name: string, phone?: string|null, email?: string|null, address?: string|null, address_province?: string|null, address_ward?: string|null, address_detail?: string|null}
 */
class ShopService
{
    /** Disk lưu ảnh cửa hàng; file được phục vụ qua /storage sau khi chạy php artisan storage:link. */
    public const IMAGE_DISK = 'public';

    /**
     * Tạo cửa hàng mới ở trạng thái chờ duyệt cho tài khoản.
     *
     * @param  ShopData  $data
     *
     * @throws ValidationException khi tài khoản đã có cửa hàng hoặc tên không tạo được slug
     */
    public function register(User $owner, array $data): Shop
    {
        $createShop = function () use ($owner, $data): Shop {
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
        };

        for ($attempt = 1; ; $attempt++) {
            try {
                return DB::transaction($createShop, 3);
            } catch (UniqueConstraintViolationException $exception) {
                $message = (string) ($exception->errorInfo[2] ?? '');

                if (! str_contains($message, 'shops_slug_unique')
                    && ! str_ends_with($message, 'UNIQUE constraint failed: shops.slug')) {
                    throw $exception;
                }

                if ($attempt === 3) {
                    throw ValidationException::withMessages([
                        'shop' => 'Chưa thể tạo đường dẫn cho cửa hàng. Vui lòng thử đăng ký lại.',
                    ]);
                }

                // Chọn lại slug trong giao dịch mới, sau khi giao dịch trước đã rollback.
            }
        }
    }

    /**
     * Cập nhật hồ sơ cửa hàng. Không đổi slug (giữ nguyên đường dẫn công khai), trạng thái và ảnh.
     *
     * @param  ShopData  $data
     */
    public function update(Shop $shop, array $data): Shop
    {
        $updated = $shop->getConnection()->transaction(function () use ($shop, $data): Shop {
            [$current, $owner] = $this->lockEditableShop($shop);
            $current->fill($this->profileAttributes($owner, $data));
            $current->save();

            return $current;
        }, 3);

        $shop->setRawAttributes($updated->getAttributes(), sync: true);
        $shop->unsetRelation('owner');

        return $shop;
    }

    /**
     * Lưu logo hoặc ảnh bìa mới cho cửa hàng, rồi xóa ảnh cũ nếu đó là ảnh hệ thống đã lưu cho chính cửa hàng này.
     * File đã được UploadShopImageRequest kiểm tra loại (theo nội dung) và dung lượng.
     *
     * @param  'logo'|'banner'  $kind
     */
    public function updateImage(Shop $shop, string $kind, UploadedFile $file): Shop
    {
        $column = $kind === 'banner' ? 'banner_url' : 'logo_url';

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
            [$updated, $previousPath] = $shop->getConnection()->transaction(function () use ($shop, $column, $path): array {
                [$current] = $this->lockEditableShop($shop);
                $previousUrl = $current->{$column};
                $current->{$column} = '/storage/'.$path;
                $current->save();

                return [$current, $previousUrl === null ? null : $this->ownUploadedImagePath($current, $previousUrl)];
            }, 3);
        } catch (Throwable $e) {
            Storage::disk(self::IMAGE_DISK)->delete($path);

            throw $e;
        }

        $shop->setRawAttributes($updated->getAttributes(), sync: true);
        $shop->unsetRelation('owner');

        if ($previousPath !== null) {
            Storage::disk(self::IMAGE_DISK)->delete($previousPath);
        }

        return $shop;
    }

    /** @return array{Shop, User} */
    private function lockEditableShop(Shop $shop): array
    {
        // Cùng thứ tự khóa với xóa tài khoản: user trước, shop sau.
        $owner = User::on($shop->getConnection()->getName())->whereKey($shop->owner_user_id)->lockForUpdate()->first();
        abort_unless($owner?->isActive(), 403, 'Không thể chỉnh sửa cửa hàng khi tài khoản chủ shop không còn hoạt động.');

        $current = $owner->shop()->whereKey($shop->id)->lockForUpdate()->first();
        abort_if($current === null || $current->status->isRestricted(), 403, 'Không thể chỉnh sửa cửa hàng đang bị khóa hoặc đã đóng.');

        return [$current, $owner];
    }

    /**
     * Đường dẫn trên disk của một ảnh do updateImage() lưu cho chính cửa hàng này, hoặc null nếu URL
     * không phải ảnh như vậy (ảnh của cửa hàng khác, file khác trong storage, link ngoài, đường dẫn có "..").
     * Chỉ ảnh khớp đúng mẫu "shops/{id cửa hàng}/{logo|banner}-{uuid}.{đuôi ảnh}" mới được phép xóa.
     */
    public function ownUploadedImagePath(Shop $shop, string $url): ?string
    {
        $pattern = '#^/storage/(shops/'.preg_quote($shop->id, '#').'/(?:logo|banner)-[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}\.(?:jpe?g|png|gif|webp))$#';

        return preg_match($pattern, $url, $matches) === 1 ? $matches[1] : null;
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
     * - nếu có tỉnh/xã/địa chỉ chi tiết thì ghép thành địa chỉ đầy đủ "chi tiết, xã, tỉnh".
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

        return [
            'shop_name' => trim($data['shop_name']),
            'phone' => $this->clean($data['phone'] ?? null),
            'email' => $this->clean($data['email'] ?? null) ?? $owner->email,
            'address' => $address,
            'address_province' => $province,
            'address_ward' => $ward,
            'address_detail' => $detail,
        ];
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
