<?php

namespace App\Http\Requests\Orders;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class CancelSuborderRequest extends FormRequest
{
    public function authorize(): bool
    {
        // Service chỉ tìm đơn của người đang đăng nhập.
        return true;
    }

    protected function prepareForValidation(): void
    {
        if (is_string($this->input('reason'))) {
            $this->merge(['reason' => trim($this->input('reason'))]);
        }
    }

    /** @return array<string, ValidationRule|array<mixed>|string> */
    public function rules(): array
    {
        return ['reason' => ['required', 'string', 'min:5', 'max:500']];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'reason.required' => 'Vui lòng cho biết lý do hủy đơn.',
            'reason.min' => 'Lý do hủy cần ít nhất 5 ký tự.',
            'reason.max' => 'Lý do hủy tối đa 500 ký tự.',
        ];
    }

    public function reason(): string
    {
        return (string) $this->validated('reason');
    }
}
