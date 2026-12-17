<?php

namespace App\Models;

use App\Enums\ShopStatus;
use Database\Factories\ShopFactory;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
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
 * @property int|null $owner_user_id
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
 * @property string|null $review_note
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read User|null $owner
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

    /** Độ dài tối đa của cột slug (VARCHAR(255)). */
    public const SLUG_MAX_LENGTH = 255;

    /**
     * Sinh slug không trùng từ tên cửa hàng: "ten-shop", "ten-shop-2", "ten-shop-3"...
     * Tên không có chữ/số nào thì dùng "shop" làm gốc. Slug luôn tối đa 255 ký tự: phần gốc được
     * cắt bớt cho vừa hậu tố (MySQL chế độ strict từ chối giá trị dài hơn cột).
     */
    public static function uniqueSlugFor(string $name): string
    {
        $base = Str::slug($name);
        $base = $base === '' ? 'shop' : $base;

        $slug = self::fitSlug($base, '');
        $suffix = 2;

        while (static::query()->where('slug', $slug)->exists()) {
            $slug = self::fitSlug($base, '-'.$suffix++);
        }

        return $slug;
    }

    private static function fitSlug(string $base, string $ending): string
    {
        return rtrim(substr($base, 0, self::SLUG_MAX_LENGTH - strlen($ending)), '-').$ending;
    }

    /** @return BelongsTo<User, $this> */
    public function owner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'owner_user_id');
    }

    /** @param Builder<Shop> $query */
    #[Scope]
    protected function openForSales(Builder $query): void
    {
        $query->where('status', ShopStatus::Active->value)
            ->whereHas('owner', fn (Builder $owner) => $owner->where('status', User::STATUS_ACTIVE));
    }
}
