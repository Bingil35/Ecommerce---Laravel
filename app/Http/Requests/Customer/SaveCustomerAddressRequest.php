<?php

namespace App\Http\Requests\Customer;

use App\Services\CustomerAddressService;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;

/** @phpstan-import-type AddressData from CustomerAddressService */
class SaveCustomerAddressRequest extends FormRequest
{
    public function authorize(): bool
    {
        // Middleware kiểm tra vai trò; service luôn truy vấn theo chủ địa chỉ.
        return true;
    }

    /** @return array<string, ValidationRule|array<mixed>|string> */
    public function rules(): array
    {
        return [
            'recipientName' => ['required', 'string', 'max:255'],
            'recipientPhone' => [
                'bail', 'required', 'string', 'max:20', 'regex:/\A[0-9+() .-]{8,20}\z/',
                function (string $attribute, mixed $value, Closure $fail): void {
                    if (is_string($value) && strlen(preg_replace('/[^0-9]/', '', $value) ?? '') < 8) {
                        $fail('Số điện thoại người nhận không hợp lệ.');
                    }
                },
            ],
            'provinceCity' => ['required', 'string', 'max:255'],
            'provinceCode' => ['required', 'string', 'regex:/\A[0-9]{2}\z/'],
            'ward' => ['required', 'string', 'max:255'],
            'wardCode' => ['required', 'string', 'regex:/\A[0-9]{5}\z/'],
            'addressDetail' => ['required', 'string', 'max:1000'],
            'isDefault' => ['sometimes', 'boolean'],
        ];
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return [
            'recipientName' => 'tên người nhận',
            'recipientPhone' => 'số điện thoại người nhận',
            'provinceCity' => 'tỉnh/thành phố',
            'provinceCode' => 'mã tỉnh/thành phố',
            'ward' => 'xã/phường',
            'wardCode' => 'mã xã/phường',
            'addressDetail' => 'địa chỉ chi tiết',
            'isDefault' => 'địa chỉ mặc định',
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        // Luồng địa chỉ luôn hiển thị tiếng Việt, kể cả khi APP_LOCALE của máy là en.
        return [
            'required' => 'Vui lòng nhập :attribute.',
            'string' => 'Thông tin :attribute phải là chuỗi ký tự.',
            'max' => 'Trường :attribute không được vượt quá :max ký tự.',
            'boolean' => 'Lựa chọn địa chỉ mặc định không hợp lệ.',
            'provinceCity.required' => 'Vui lòng chọn tỉnh/thành phố.',
            'provinceCode.required' => 'Vui lòng chọn tỉnh/thành phố.',
            'provinceCode.regex' => 'Mã tỉnh/thành phố phải gồm 2 chữ số.',
            'ward.required' => 'Vui lòng chọn xã/phường.',
            'wardCode.required' => 'Vui lòng chọn xã/phường.',
            'wardCode.regex' => 'Mã xã/phường phải gồm 5 chữ số.',
            'recipientPhone.regex' => 'Số điện thoại người nhận không hợp lệ.',
        ];
    }

    protected function failedValidation(Validator $validator): never
    {
        throw new HttpResponseException(response()->json([
            'message' => 'Vui lòng kiểm tra thông tin địa chỉ.',
            'errors' => $validator->errors()->messages(),
        ], 422));
    }

    /** @return AddressData */
    public function addressData(): array
    {
        return [
            'recipient_name' => (string) $this->validated('recipientName'),
            'recipient_phone' => (string) $this->validated('recipientPhone'),
            'province_city' => (string) $this->validated('provinceCity'),
            'province_code' => (string) $this->validated('provinceCode'),
            'ward' => (string) $this->validated('ward'),
            'ward_code' => (string) $this->validated('wardCode'),
            'address_detail' => (string) $this->validated('addressDetail'),
        ];
    }
}
