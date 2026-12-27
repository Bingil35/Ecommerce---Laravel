<?php

namespace App\Services\Vouchers;

use App\Enums\ShopStatus;
use App\Models\Coupon;
use App\Models\Shop;
use App\Models\User;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class ShopVouchers
{
    public function ownedShop(User $actor): Shop
    {
        abort_unless($actor->hasRole('SHOP_OWNER'), 403, 'Bạn không có quyền quản lý voucher shop.');
        $shop = $actor->shop()->first();
        abort_if($shop === null, 404, 'Bạn chưa có cửa hàng để quản lý voucher.');

        return $shop;
    }

    /** @param array<string, mixed> $input */
    public function save(User $actor, array $input, ?string $id = null, bool $platform = false): Coupon
    {
        try {
            return DB::transaction(function () use ($actor, $input, $id, $platform): Coupon {
                $shop = $this->lockIssuer($actor, $platform);
                $coupon = $id === null ? new Coupon : $this->ownedCoupon($shop, $id);
                if ($id !== null) {
                    $this->checkRevision($coupon, (int) $input['revision']);
                }
                if (($input['usageLimit'] ?? null) !== null && (int) $input['usageLimit'] < $coupon->used_count) {
                    throw ValidationException::withMessages(['usageLimit' => 'Hạn mức không được nhỏ hơn số lượt đã dùng.']);
                }
                if (Coupon::query()->where('issuer_key', $shop->id ?? 'PLATFORM')
                    ->where('code', $input['code'])->when($id !== null, fn ($query) => $query->where('id', '<>', $id))->exists()) {
                    throw ValidationException::withMessages(['code' => 'Mã voucher đã tồn tại. Vui lòng chọn mã khác.']);
                }

                $coupon->fill([
                    'shop_id' => $shop?->id, 'scope' => $platform ? 'PLATFORM' : 'SHOP', 'code' => $input['code'],
                    'discount_type' => $input['discountType'], 'discount_value' => $input['discountValue'],
                    'minimum_order' => $input['minimumOrder'] ?? null,
                    'maximum_discount' => $input['maximumDiscount'] ?? null,
                    'usage_limit' => $input['usageLimit'] ?? null,
                    'start_at' => empty($input['startAt']) ? null : Carbon::parse($input['startAt'])->utc(),
                    'end_at' => empty($input['endAt']) ? null : Carbon::parse($input['endAt'])->utc(),
                    'status' => $input['status'],
                ]);
                $coupon->revision = $id === null ? 1 : $coupon->revision + 1;
                $coupon->save();
                if ($platform) {
                    $this->audit($coupon, $actor);
                }

                return $coupon->refresh();
            }, 5);
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['code' => 'Mã voucher đã tồn tại. Vui lòng chọn mã khác.']);
        }
    }

    public function disable(User $actor, string $id, int $revision, bool $platform = false): Coupon
    {
        return DB::transaction(function () use ($actor, $id, $revision, $platform): Coupon {
            $coupon = $this->ownedCoupon($this->lockIssuer($actor, $platform), $id);
            if ($coupon->status !== 'INACTIVE') {
                $this->checkRevision($coupon, $revision);
                $coupon->status = 'INACTIVE';
                $coupon->revision++;
                $coupon->save();
                if ($platform) {
                    $this->audit($coupon, $actor);
                }
            }

            return $coupon;
        }, 5);
    }

    private function audit(Coupon $coupon, User $actor): void
    {
        DB::table('platform_coupon_audits')->insert([
            'coupon_id' => $coupon->id, 'admin_id' => $actor->id, 'revision' => $coupon->revision,
            'snapshot' => $coupon->toJson(), 'created_at' => now(),
        ]);
    }

    private function lockIssuer(User $actor, bool $platform): ?Shop
    {
        // Same lock order as shop/account management: owner, shop, then voucher.
        $current = User::query()->whereKey($actor->id)->lockForUpdate()->first();
        if ($platform) {
            abort_unless($current?->isActive() && $current->hasVerifiedEmail() && $current->hasRole('ADMIN'), 403);

            return null;
        }
        abort_unless($current?->isActive() && $current->hasVerifiedEmail() && $current->hasRole('SHOP_OWNER'), 403,
            'Tài khoản không có quyền quản lý voucher shop.');
        $shop = $current->shop()->lockForUpdate()->first();
        abort_if($shop === null, 404, 'Bạn chưa có cửa hàng để quản lý voucher.');
        if ($shop->status !== ShopStatus::Active) {
            throw ValidationException::withMessages(['coupon' => 'Cửa hàng phải đang hoạt động để thay đổi voucher.']);
        }

        return $shop;
    }

    private function ownedCoupon(?Shop $shop, string $id): Coupon
    {
        $coupon = Coupon::query()->where('shop_id', $shop?->id)->where('scope', $shop === null ? 'PLATFORM' : 'SHOP')->whereKey($id)->lockForUpdate()->first();
        abort_if($coupon === null, 404, 'Không tìm thấy voucher.');

        return $coupon;
    }

    private function checkRevision(Coupon $coupon, int $revision): void
    {
        if ($coupon->revision !== $revision) {
            throw ValidationException::withMessages(['coupon' => 'Dữ liệu đã thay đổi. Vui lòng tải lại danh sách trước khi cập nhật.']);
        }
    }
}
