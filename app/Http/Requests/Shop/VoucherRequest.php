<?php

namespace App\Http\Requests\Shop;

use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Validation\ValidationException;

abstract class VoucherRequest extends FormRequest
{
    public function expectsJson(): bool
    {
        return $this->is('api/*') || parent::expectsJson();
    }

    public function platform(): bool
    {
        return $this->routeIs('admin.coupons.*', 'api.admin.coupons.*');
    }

    public function authorize(): bool
    {
        return $this->user()?->hasRole($this->platform() ? 'ADMIN' : 'SHOP_OWNER') ?? false;
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'required' => 'Vui lòng nhập :attribute.', 'string' => ':attribute phải là chuỗi ký tự.',
            'integer' => ':attribute phải là số nguyên.', 'numeric' => ':attribute phải là số.',
            'min' => ':attribute phải từ :min trở lên.', 'max' => ':attribute vượt giới hạn :max.',
            'in' => ':attribute không hợp lệ.', 'regex' => ':attribute không đúng định dạng.',
            'date' => ':attribute không hợp lệ.', 'gt' => ':attribute phải lớn hơn :value.',
        ];
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return [
            'code' => 'mã voucher', 'discountType' => 'loại giảm giá', 'discountValue' => 'giá trị giảm',
            'minimumOrder' => 'giá trị đơn tối thiểu', 'maximumDiscount' => 'mức giảm tối đa',
            'usageLimit' => 'hạn mức sử dụng', 'startAt' => 'thời gian bắt đầu', 'endAt' => 'thời gian kết thúc',
            'status' => 'trạng thái', 'revision' => 'phiên bản dữ liệu', 'search' => 'từ khóa', 'page' => 'số trang',
        ];
    }

    protected function failedValidation(Validator $validator): never
    {
        if ($this->expectsJson()) {
            throw new HttpResponseException(response()->json([
                'success' => false, 'message' => 'Vui lòng kiểm tra thông tin đã nhập.', 'errors' => $validator->errors(),
            ], 422));
        }

        throw (new ValidationException($validator))->errorBag($this->errorBag)->redirectTo($this->getRedirectUrl());
    }
}
