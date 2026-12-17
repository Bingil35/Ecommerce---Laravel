<?php

namespace App\Http\Requests\Admin;

use App\Enums\ShopStatus;
use App\Services\Admin\AccountShopManagement;
use Illuminate\Validation\Rule;

class ChangeStatusRequest extends AdminRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'status' => ['required', Rule::in($this->route('shop') !== null ? array_column(ShopStatus::cases(), 'value') : AccountShopManagement::USER_STATUSES)],
            'version' => ['required', 'string', 'size:64', 'regex:/\A[0-9a-f]{64}\z/'],
            'note' => ['nullable', 'string', 'max:1000'],
        ];
    }
}
