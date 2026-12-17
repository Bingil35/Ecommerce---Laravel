<?php

namespace App\Http\Requests\Shop;

class ListVoucherRequest extends VoucherRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'search' => ['nullable', 'string', 'max:30'],
            'status' => ['nullable', 'in:ACTIVE,INACTIVE,SCHEDULED,EXPIRED,EXHAUSTED'],
            'page' => ['nullable', 'integer', 'min:1'],
        ];
    }
}
