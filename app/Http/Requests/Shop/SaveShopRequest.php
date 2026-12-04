<?php

namespace App\Http\Requests\Shop;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;

/**
 * Dữ liệu tạo hoặc cập nhật cửa hàng.
 *
 * Tên trường dùng camelCase để khớp với CreateShopRequest của frontend React
 * (frontend/src/services/shop/shopTypes.ts).
 */
class SaveShopRequest extends FormRequest
{
    /**
     * Quyền gọi (khách hàng / chủ shop) do middleware của route và policy kiểm tra.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'shopName' => [
                'required',
                'string',
                'max:255',
                function (string $attribute, mixed $value, Closure $fail): void {
                    if (is_string($value) && Str::slug($value) === '') {
                        $fail('Tên cửa hàng không hợp lệ.');
                    }
                },
            ],
            'phone' => ['nullable', 'string', 'regex:/^0\d{9}$/'],
            'email' => ['nullable', 'string', 'max:255', 'email'],
            'address' => ['nullable', 'string', 'max:1000'],
            'addressProvince' => ['nullable', 'string', 'max:120', 'required_with:addressWard,addressDetail'],
            'addressWard' => ['nullable', 'string', 'max:160', 'required_with:addressProvince,addressDetail'],
            'addressDetail' => ['nullable', 'string', 'max:1000'],
            'logoUrl' => ['nullable', 'string', 'max:2048'],
            'bannerUrl' => ['nullable', 'string', 'max:2048'],
        ];
    }

    /**
     * Get custom messages for validator errors.
     *
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'shopName.required' => 'Tên cửa hàng là bắt buộc.',
            'shopName.max' => 'Tên cửa hàng tối đa 255 ký tự.',
            'phone.regex' => 'Số điện thoại cửa hàng phải gồm 10 chữ số và bắt đầu bằng 0.',
            'email.email' => 'Email cửa hàng không hợp lệ.',
            'email.max' => 'Email cửa hàng không hợp lệ.',
            'addressProvince.required_with' => 'Vui lòng chọn đầy đủ tỉnh/thành phố và xã/phường.',
            'addressWard.required_with' => 'Vui lòng chọn đầy đủ tỉnh/thành phố và xã/phường.',
        ];
    }

    /**
     * Dữ liệu đã kiểm tra, đổi sang tên cột của bảng shops.
     * logo_url / banner_url chỉ có mặt khi request gửi lên, để cập nhật thông tin không xóa mất ảnh cũ.
     *
     * @return array{shop_name: string, phone: string|null, email: string|null, address: string|null, address_province: string|null, address_ward: string|null, address_detail: string|null, logo_url?: string|null, banner_url?: string|null}
     */
    public function shopData(): array
    {
        $data = [
            'shop_name' => (string) $this->validated('shopName'),
            'phone' => $this->validatedString('phone'),
            'email' => $this->validatedString('email'),
            'address' => $this->validatedString('address'),
            'address_province' => $this->validatedString('addressProvince'),
            'address_ward' => $this->validatedString('addressWard'),
            'address_detail' => $this->validatedString('addressDetail'),
        ];

        if ($this->has('logoUrl')) {
            $data['logo_url'] = $this->validatedString('logoUrl');
        }

        if ($this->has('bannerUrl')) {
            $data['banner_url'] = $this->validatedString('bannerUrl');
        }

        return $data;
    }

    private function validatedString(string $key): ?string
    {
        $value = $this->validated($key);

        return is_string($value) ? $value : null;
    }
}
