<?php

namespace App\Models;

use App\Enums\ShopStatus;
use Database\Factories\ShopFactory;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

/**
 * Cửa hàng, theo bảng shops trong "Danh sách bảng" (khóa chính UUID).
 *
 * @property string $id
 * @property int $owner_user_id
 * @property string $shop_name
 * @property string $slug
 * @property string|null $logo_url
 * @property string|null $banner_url
 * @property string|null $phone
 * @property string|null $email
 * @property string|null $address
 * @property string|null $address_province
 * @property string|null $address_ward
 * @property string|null $address_detail
 * @property string $rating_average
 * @property int $rating_count
 * @property int $followers_count
 * @property ShopStatus $status
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read User $owner
 */
class Shop extends Model
{
    /** @use HasFactory<ShopFactory> */
    use HasFactory, HasUuids;

    protected $fillable = [
        'owner_user_id',
        'shop_name',
        'slug',
        'logo_url',
        'banner_url',
        'phone',
        'email',
        'address',
        'address_province',
        'address_ward',
        'address_detail',
        'status',
    ];

    /**
     * Giá trị mặc định khi tạo mới (khớp với default trong migration).
     *
     * @var array<string, mixed>
     */
    protected $attributes = [
        'status' => 'PENDING',
        'rating_average' => '0.00',
        'rating_count' => 0,
        'followers_count' => 0,
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'status' => ShopStatus::class,
            'rating_average' => 'decimal:2',
            'rating_count' => 'integer',
            'followers_count' => 'integer',
        ];
    }

    /**
     * Cửa hàng nào cũng có slug (đường dẫn công khai /shop/{slug}), kể cả khi được tạo không qua ShopService.
     */
    protected static function booted(): void
    {
        static::creating(function (Shop $shop): void {
            if (blank($shop->slug)) {
                $shop->slug = static::uniqueSlugFor($shop->shop_name);
            }
        });
    }

    /**
     * Sinh slug không trùng từ tên cửa hàng: "ten-shop", "ten-shop-2", "ten-shop-3"...
     * Tên không có chữ/số nào thì dùng "shop" làm gốc.
     */
    public static function uniqueSlugFor(string $name): string
    {
        $base = Str::slug($name);
        $base = $base === '' ? 'shop' : $base;

        $slug = $base;
        $suffix = 2;

        while (static::query()->where('slug', $slug)->exists()) {
            $slug = $base.'-'.$suffix++;
        }

        return $slug;
    }

    /** @return BelongsTo<User, $this> */
    public function owner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'owner_user_id');
    }
}
