<?php

namespace App\Http\Requests\Shop;

class DisableVoucherRequest extends VoucherRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return ['revision' => ['required', 'integer', 'min:1']];
    }
}
