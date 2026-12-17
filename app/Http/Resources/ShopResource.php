<?php

namespace App\Http\Resources;

use App\Models\Shop;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * JSON cửa hàng theo đúng ShopResponse mà frontend React đang dùng
 * (frontend/src/services/shop/shopTypes.ts): tên trường camelCase, id dạng chuỗi.
 *
 * @mixin Shop
 */
class ShopResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => (string) $this->id,
            'shopName' => $this->shop_name,
            'slug' => $this->slug,
            'logoUrl' => $this->logo_url,
            'bannerUrl' => $this->banner_url,
            'phone' => $this->phone,
            'email' => $this->email,
            'address' => $this->address,
            'addressProvince' => $this->address_province,
            'addressWard' => $this->address_ward,
            'addressDetail' => $this->address_detail,
            'status' => $this->status->value,
            'reviewNote' => $this->review_note,
            'createdAt' => $this->created_at?->toIso8601String(),
        ];
    }
}
