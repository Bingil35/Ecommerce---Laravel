<?php

namespace App\Http\Requests\Shop;

use App\Models\Coupon;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Validator;

class SaveVoucherRequest extends VoucherRequest
{
    protected function prepareForValidation(): void
    {
        if (is_string($this->input('code'))) {
            $this->merge(['code' => strtoupper(trim($this->input('code')))]);
        }
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        $money = ['nullable', 'numeric', 'regex:/\A[0-9]{1,12}(?:\.[0-9]{1,2})?\z/'];
        $date = ['nullable', 'date', 'regex:/\A\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}(?:\.\d{1,6})?(?:Z|[+-]\d{2}:\d{2})\z/'];

        return [
            'code' => ['required', 'string', 'max:30', 'regex:/\A[A-Z0-9][A-Z0-9_-]*\z/'],
            'discountType' => ['required', 'in:PERCENTAGE,FIXED_AMOUNT'],
            'discountValue' => ['required', 'integer', 'min:1', 'max:'.($this->input('discountType') === 'PERCENTAGE' ? 100 : Coupon::MAX_COUNT)],
            'minimumOrder' => $money, 'maximumDiscount' => [...$money, 'gt:0'],
            'usageLimit' => ['nullable', 'integer', 'min:1', 'max:'.Coupon::MAX_COUNT],
            'startAt' => $date, 'endAt' => $date,
            'status' => ['required', 'in:ACTIVE,INACTIVE'],
            'revision' => [$this->isMethod('put') ? 'required' : 'nullable', 'integer', 'min:1'],
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            if (! $validator->errors()->has('startAt') && ! $validator->errors()->has('endAt')
                && $this->filled('startAt') && $this->filled('endAt')
                && Carbon::parse($this->string('endAt')->toString())->getTimestamp() <= Carbon::parse($this->string('startAt')->toString())->getTimestamp()) {
                $validator->errors()->add('endAt', 'Thời gian kết thúc phải sau thời gian bắt đầu.');
            }
        });
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return parent::messages() + [
            'code.regex' => 'Mã voucher chỉ gồm chữ không dấu, số, dấu gạch ngang và gạch dưới.',
            'discountValue.max' => $this->input('discountType') === 'PERCENTAGE'
                ? 'Mức giảm phần trăm không được vượt quá 100.' : 'Giá trị giảm vượt giới hạn cho phép.',
            'minimumOrder.regex' => 'Đơn tối thiểu không được âm, tối đa 12 chữ số và 2 số thập phân.',
            'maximumDiscount.regex' => 'Mức giảm tối đa phải hợp lệ, tối đa 12 chữ số và 2 số thập phân.',
        ];
    }
}
