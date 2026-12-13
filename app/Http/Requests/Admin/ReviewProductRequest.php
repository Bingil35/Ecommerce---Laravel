<?php

namespace App\Http\Requests\Admin;

use Illuminate\Validation\Rule;

class ReviewProductRequest extends AdminRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'status' => ['required', Rule::in(['ACTIVE', 'REJECTED'])],
            'note' => ['nullable', 'string', 'max:1000', 'required_if:status,REJECTED'],
            ...($this->route('product') !== null ? [
                'revision' => ['required', 'integer', 'min:1'],
            ] : [
                'products' => ['required', 'array', 'min:1', 'max:100'],
                'products.*.id' => ['required', 'uuid', 'distinct'],
                'products.*.revision' => ['required', 'integer', 'min:1'],
            ]),
        ];
    }
}
