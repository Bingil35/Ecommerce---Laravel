<?php

namespace App\Http\Requests\Admin;

use App\Enums\ShopStatus;
use App\Services\Admin\AccountShopManagement;
use Illuminate\Validation\Rule;

class ManagementIndexRequest extends AdminRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'search' => ['nullable', 'string', 'max:100'],
            'status' => ['nullable', Rule::in($this->is('admin/shops', 'api/admin/shops') ? array_column(ShopStatus::cases(), 'value') : AccountShopManagement::USER_STATUSES)],
            'role' => ['nullable', Rule::in(['CUSTOMER', 'SHOP_OWNER', 'ADMIN'])],
            'page' => ['sometimes', 'integer', 'min:1'],
        ];
    }
}
