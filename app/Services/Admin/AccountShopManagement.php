<?php

namespace App\Services\Admin;

use App\Enums\ShopStatus;
use App\Models\Shop;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use RuntimeException;

class AccountShopManagement
{
    public const USER_STATUSES = ['ACTIVE', 'INACTIVE', 'SUSPENDED', 'BANNED'];

    public const SHOP_TRANSITIONS = [
        'PENDING' => ['ACTIVE', 'REJECTED', 'CLOSED'],
        'REJECTED' => ['PENDING', 'ACTIVE', 'CLOSED'],
        'ACTIVE' => ['PAUSED', 'SUSPENDED', 'CLOSED'],
        'PAUSED' => ['ACTIVE', 'SUSPENDED', 'CLOSED'],
        'SUSPENDED' => ['ACTIVE', 'PAUSED', 'CLOSED'],
        'CLOSED' => [],
    ];

    public function __construct(private ModerationNotifications $notifications) {}

    /** @return array<string, mixed> */
    public function userData(User $user): array
    {
        return [
            'id' => $user->id, 'name' => $user->name, 'email' => $user->email,
            'status' => $user->status, 'roles' => $user->roles->pluck('name')->all(),
            'allowed_statuses' => self::USER_STATUSES,
            'created_at' => $user->created_at?->toIso8601String(),
            'last_login_at' => $user->last_login_at?->toIso8601String(),
            'email_verified_at' => $user->email_verified_at?->toIso8601String(),
            'version' => $this->version($user, ['id', 'name', 'email', 'status', 'updated_at']),
        ];
    }

    /** @return array<string, mixed> */
    public function shopData(Shop $shop): array
    {
        return [
            ...$shop->only(['id', 'shop_name', 'slug', 'phone', 'email', 'address', 'address_province', 'address_ward', 'address_detail', 'logo_url', 'banner_url', 'review_note']),
            'status' => $shop->status->value,
            'allowed_statuses' => self::SHOP_TRANSITIONS[$shop->status->value],
            'created_at' => $shop->created_at?->toIso8601String(),
            'owner' => $shop->owner?->only(['id', 'name', 'email', 'status']),
            'version' => $this->version($shop, ['id', 'owner_user_id', 'shop_name', 'phone', 'email', 'address', 'address_province', 'address_ward', 'address_detail', 'logo_url', 'banner_url', 'status', 'review_note', 'updated_at']),
        ];
    }

    public function userStatus(User $actor, int $id, string $status, string $version, ?string $note): User
    {
        return DB::transaction(function () use ($actor, $id, $status, $version, $note) {
            // Khóa theo cùng thứ tự để hai admin không thể khóa lẫn nhau đồng thời.
            $users = User::query()->whereIn('id', [$actor->id, $id])->orderBy('id')->lockForUpdate()->get()->keyBy('id');
            $admin = $users->get($actor->id);
            abort_unless($admin?->isActive() && $admin->hasRole('ADMIN'), 403);
            $user = $users->get($id);
            abort_if($user === null, 404);
            if (! in_array($status, self::USER_STATUSES, true)) {
                throw ValidationException::withMessages(['status' => 'Trạng thái tài khoản không hợp lệ.']);
            }
            $this->checkVersion($this->userData($user)['version'], $version);
            if ($user->status === $status) {
                return $user;
            }
            if ($id === $admin->id && $status !== User::STATUS_ACTIVE) {
                throw ValidationException::withMessages(['status' => 'Bạn không thể khóa tài khoản đang dùng để quản trị.']);
            }
            $user->forceFill(['status' => $status]);
            if ($status !== User::STATUS_ACTIVE) {
                $user->remember_token = Str::random(60);
            }
            $this->save($user);
            if ($status !== User::STATUS_ACTIVE) {
                $user->terminateSessions();
            }
            $this->notifications->send($user->id, 'SYSTEM', null, 'Cập nhật trạng thái tài khoản',
                'Trạng thái tài khoản: '.$this->label($status).$this->note($note));

            return $user;
        }, 3);
    }

    public function shopStatus(User $actor, string $id, string $status, string $version, ?string $note): Shop
    {
        return DB::transaction(function () use ($actor, $id, $status, $version, $note) {
            abort_unless($actor->isActive() && $actor->hasRole('ADMIN'), 403);
            $snapshot = Shop::query()->findOrFail($id);
            // Cùng thứ tự khóa user -> shop với sửa hồ sơ và xóa tài khoản hiện có.
            $owner = User::query()->whereKey($snapshot->owner_user_id)->lockForUpdate()->first();
            $shop = Shop::query()->whereKey($id)->lockForUpdate()->firstOrFail();
            $this->checkVersion($this->shopData($shop)['version'], $version);
            abort_if($shop->owner_user_id !== $snapshot->owner_user_id, 409, 'Chủ cửa hàng đã thay đổi. Vui lòng tải lại.');
            abort_if($shop->owner_user_id === $actor->id, 403, 'Bạn không thể tự duyệt cửa hàng của mình.');
            if ($shop->status->value === $status) {
                return $shop;
            }
            if (! in_array($status, self::SHOP_TRANSITIONS[$shop->status->value], true)) {
                throw ValidationException::withMessages(['status' => 'Không thể chuyển cửa hàng sang trạng thái đã chọn.']);
            }
            if (in_array($status, ['REJECTED', 'SUSPENDED', 'CLOSED'], true) && blank($note)) {
                throw ValidationException::withMessages(['note' => 'Vui lòng nhập lý do từ chối, đình chỉ hoặc đóng cửa hàng.']);
            }
            if ($status === 'ACTIVE' && (! $owner?->isActive() || ! $owner->hasVerifiedEmail())) {
                throw ValidationException::withMessages(['status' => 'Chủ shop phải đang hoạt động và đã xác minh email trước khi mở bán.']);
            }
            $shop->status = ShopStatus::from($status);
            $shop->setAttribute('review_note', $note);
            $this->save($shop);
            if ($status === 'ACTIVE') {
                $owner->assignRole('SHOP_OWNER');
            }
            if ($owner !== null) {
                $this->notifications->send($owner->id, 'SHOP', $shop->id, 'Cập nhật cửa hàng '.$shop->shop_name,
                    'Trạng thái cửa hàng: '.$this->label($status).$this->note($note));
            }

            return $shop;
        }, 3);
    }

    /** @param list<string> $fields */
    private function version(Model $model, array $fields): string
    {
        $data = [];
        foreach ($fields as $field) {
            $data[$field] = $model->getRawOriginal($field);
        }

        return hash('sha256', json_encode($data, JSON_THROW_ON_ERROR));
    }

    private function checkVersion(string $current, string $submitted): void
    {
        if (! hash_equals($current, $submitted)) {
            throw ValidationException::withMessages(['version' => 'Dữ liệu đã thay đổi. Vui lòng tải lại danh sách trước khi cập nhật.']);
        }
    }

    private function save(Model $model): void
    {
        if (! $model->save()) {
            throw new RuntimeException('Unable to save moderation decision.');
        }
    }

    private function label(string $status): string
    {
        return ['ACTIVE' => 'Đang hoạt động', 'INACTIVE' => 'Không hoạt động', 'SUSPENDED' => 'Bị đình chỉ',
            'BANNED' => 'Bị cấm', 'PENDING' => 'Chờ duyệt', 'REJECTED' => 'Bị từ chối',
            'PAUSED' => 'Tạm nghỉ', 'CLOSED' => 'Đã đóng'][$status];
    }

    private function note(?string $note): string
    {
        return filled($note) ? '. Lý do: '.$note : '.';
    }
}
