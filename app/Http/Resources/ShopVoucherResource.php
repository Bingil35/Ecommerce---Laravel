<?php

namespace App\Http\Resources;

use App\Models\Coupon;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin Coupon */
class ShopVoucherResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        $state = match (true) {
            $this->status !== 'ACTIVE' => 'INACTIVE',
            $this->end_at !== null && $this->end_at->lte(now()) => 'EXPIRED',
            $this->usage_limit !== null && $this->used_count >= $this->usage_limit => 'EXHAUSTED',
            $this->start_at !== null && $this->start_at->gt(now()) => 'SCHEDULED',
            default => 'ACTIVE',
        };

        return [
            'id' => $this->id, 'shopId' => $this->shop_id, 'scope' => $this->scope,
            'code' => $this->code, 'discountType' => $this->discount_type, 'discountValue' => $this->discount_value,
            'minimumOrder' => $this->minimum_order, 'maximumDiscount' => $this->maximum_discount,
            'usageLimit' => $this->usage_limit, 'usedCount' => $this->used_count,
            'startAt' => $this->start_at?->toIso8601String(), 'endAt' => $this->end_at?->toIso8601String(),
            'status' => $this->status, 'state' => $state, 'revision' => $this->revision,
            'createdAt' => $this->created_at?->toIso8601String(),
        ];
    }
}
