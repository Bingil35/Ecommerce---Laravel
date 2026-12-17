<?php

namespace App\Http\Resources;

use App\Models\UserAddress;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin UserAddress */
class CustomerAddressResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'recipientName' => $this->recipient_name,
            'recipientPhone' => $this->recipient_phone,
            'provinceCity' => $this->province_city,
            'provinceCode' => $this->province_code,
            'ward' => $this->ward,
            'wardCode' => $this->ward_code,
            'addressDetail' => $this->address_detail,
            'isDefault' => $this->is_default,
            'createdAt' => $this->created_at?->toIso8601String(),
            'updatedAt' => $this->updated_at?->toIso8601String(),
        ];
    }
}
