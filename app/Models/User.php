<?php

namespace App\Models;

use App\Notifications\QueuedResetPassword;
use App\Notifications\QueuedVerifyEmail;
use Database\Factories\UserFactory;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Database\Eloquent\Attributes\Appends;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Filesystem\FilesystemAdapter;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use InvalidArgumentException;

/**
 * @property bool $coupon_restricted
 * @property int $id
 * @property string $name
 * @property string $email
 * @property string|null $avatar_url
 * @property-read string|null $avatar
 * @property Carbon|null $email_verified_at
 * @property string $password
 * @property string $status
 * @property string|null $two_factor_secret
 * @property string|null $two_factor_recovery_codes
 * @property Carbon|null $two_factor_confirmed_at
 * @property string|null $remember_token
 * @property Carbon|null $last_login_at
 * @property Carbon|null $terms_accepted_at
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read Shop|null $shop
 */
#[Appends(['avatar'])]
#[Fillable(['name', 'email', 'password'])]
#[Hidden(['coupon_restricted_by', 'coupon_restricted', 'coupon_restricted_at', 'coupon_restriction_reason', 'coupon_restriction_reviewed_at', 'coupon_restriction_reviewed_by', 'password', 'two_factor_secret', 'two_factor_recovery_codes', 'remember_token'])]
class User extends Authenticatable implements MustVerifyEmail
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable;

    protected $attributes = ['avatar_url' => null];

    public const STATUS_ACTIVE = 'ACTIVE';

    /** Chưa kích hoạt hoặc bị vô hiệu hóa. */
    public const STATUS_INACTIVE = 'INACTIVE';

    /** Bị tạm khóa (có thể mở lại). */
    public const STATUS_SUSPENDED = 'SUSPENDED';

    /** Bị cấm vĩnh viễn. */
    public const STATUS_BANNED = 'BANNED';

    /**
     * Các trạng thái bị khóa hợp lệ. Đăng nhập chỉ dựa vào isActive(): mọi giá trị
     * khác ACTIVE (kể cả giá trị lạ không nằm trong danh sách này) đều bị chặn.
     */
    public const LOCKED_STATUSES = [
        self::STATUS_INACTIVE,
        self::STATUS_SUSPENDED,
        self::STATUS_BANNED,
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'coupon_restricted' => 'boolean',
            'email_verified_at' => 'datetime',
            'last_login_at' => 'datetime',
            'terms_accepted_at' => 'datetime',
            'password' => 'hashed',
        ];
    }

    /** @return Attribute<string|null, string|null> */
    protected function avatarUrl(): Attribute
    {
        return Attribute::make(
            get: function (): ?string {
                $path = $this->avatarStoragePath();

                if ($path === null) {
                    return null;
                }

                /** @var FilesystemAdapter $disk */
                $disk = Storage::disk('public');

                return $disk->url($path);
            },
            set: fn (?string $path): ?string => $path,
        );
    }

    /** @return Attribute<string|null, never> */
    protected function avatar(): Attribute
    {
        return Attribute::get(fn (): ?string => $this->avatar_url);
    }

    /**
     * Resolve an owned storage path, including URLs saved before paths were stored.
     */
    public function avatarStoragePath(): ?string
    {
        $path = $this->getAttributes()['avatar_url'] ?? null;

        if (! is_string($path) || $path === '') {
            return null;
        }

        // Legacy URLs may include a previous host or an application subdirectory.
        if (Str::startsWith($path, ['http://', 'https://', '/'])) {
            $urlPath = parse_url($path, PHP_URL_PATH);

            if (! is_string($urlPath)) {
                return null;
            }

            $storageOffset = strrpos($urlPath, '/storage/');

            if ($storageOffset === false) {
                return null;
            }

            $path = substr($urlPath, $storageOffset + strlen('/storage/'));
        }

        $directory = 'avatars/'.$this->getKey().'/';

        if (! str_starts_with($path, $directory)) {
            return null;
        }

        $filename = substr($path, strlen($directory));

        return preg_match('/\A[A-Za-z0-9][A-Za-z0-9._-]*\z/', $filename) === 1 ? $path : null;
    }

    /** @return BelongsToMany<Role, $this, UserRole> */
    public function roles(): BelongsToMany
    {
        return $this->belongsToMany(Role::class, 'user_roles')->using(UserRole::class)->withTimestamps();
    }

    /** @return HasMany<UserAddress, $this> */
    public function addresses(): HasMany
    {
        return $this->hasMany(UserAddress::class);
    }

    /** @return HasMany<Shop, $this> */
    public function shops(): HasMany
    {
        return $this->hasMany(Shop::class, 'owner_user_id');
    }

    /**
     * Cửa hàng của tài khoản. Mỗi tài khoản tối đa một cửa hàng (owner_user_id là unique).
     *
     * @return HasOne<Shop, $this>
     */
    public function shop(): HasOne
    {
        return $this->hasOne(Shop::class, 'owner_user_id');
    }

    public function hasRole(string ...$roles): bool
    {
        return $this->roles()->whereIn('name', $roles)->exists();
    }

    public function assignRole(string $role): void
    {
        $this->roles()->syncWithoutDetaching([Role::firstOrCreate(['name' => $role])->id]);
    }

    public function isActive(): bool
    {
        return $this->status === self::STATUS_ACTIVE;
    }

    /**
     * Gửi mail đặt lại mật khẩu qua hàng đợi (xem QueuedResetPassword).
     */
    public function sendPasswordResetNotification(#[\SensitiveParameter] $token): void
    {
        $this->notify(new QueuedResetPassword($token));
    }

    /**
     * Gửi mail xác minh email qua hàng đợi (xem QueuedVerifyEmail).
     */
    public function sendEmailVerificationNotification(): void
    {
        $this->notify(new QueuedVerifyEmail);
    }

    /**
     * Khóa tài khoản: đặt một trạng thái khóa (mặc định INACTIVE), đổi remember_token
     * (vô hiệu cookie "ghi nhớ") và hủy mọi phiên đăng nhập đang tồn tại của người dùng.
     *
     * @throws InvalidArgumentException nếu $status không thuộc LOCKED_STATUSES
     */
    public function lock(string $status = self::STATUS_INACTIVE): void
    {
        if (! in_array($status, self::LOCKED_STATUSES, true)) {
            throw new InvalidArgumentException("Trạng thái khóa không hợp lệ: {$status}");
        }

        $this->forceFill([
            'status' => $status,
            'remember_token' => Str::random(60),
        ])->save();

        $this->terminateSessions();
    }

    public function unlock(): void
    {
        $this->forceFill([
            'status' => self::STATUS_ACTIVE,
        ])->save();
    }

    /**
     * Xóa toàn bộ phiên của người dùng trong bảng sessions (SESSION_DRIVER=database).
     * Dùng khi khóa tài khoản và sau khi đặt lại mật khẩu.
     */
    public function terminateSessions(?string $exceptSessionId = null): void
    {
        DB::connection(config('session.connection'))
            ->table(config('session.table', 'sessions'))
            ->where('user_id', $this->getKey())
            ->when($exceptSessionId != null, fn ($query) => $query->where('id', '!=', $exceptSessionId))
            ->delete();
    }
}
