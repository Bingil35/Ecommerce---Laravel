<?php

namespace App\Http\Requests\Admin;

use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Validation\ValidationException;

abstract class AdminRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->isActive() === true && $this->user()->hasRole('ADMIN');
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'required' => 'Vui lòng nhập :attribute.',
            'required_if' => 'Vui lòng nhập lý do từ chối.',
            'string' => 'Thông tin :attribute không hợp lệ.',
            'in' => 'Lựa chọn :attribute không hợp lệ.',
            'max' => 'Trường :attribute vượt quá giới hạn :max.',
            'min' => 'Trường :attribute phải có giá trị tối thiểu :min.',
            'size' => 'Phiên bản dữ liệu không hợp lệ. Vui lòng tải lại trang.',
            'regex' => 'Phiên bản dữ liệu không hợp lệ. Vui lòng tải lại trang.',
            'integer' => 'Trường :attribute phải là số nguyên.',
            'array' => 'Danh sách :attribute không hợp lệ.',
            'uuid' => 'Mã sản phẩm không hợp lệ.',
            'distinct' => 'Không được chọn trùng sản phẩm.',
        ];
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return [
            'status' => 'trạng thái', 'version' => 'phiên bản dữ liệu', 'note' => 'lý do',
            'search' => 'từ khóa tìm kiếm', 'page' => 'trang', 'role' => 'vai trò',
            'revision' => 'phiên bản sản phẩm', 'products' => 'sản phẩm',
            'products.*.id' => 'mã sản phẩm', 'products.*.revision' => 'phiên bản sản phẩm',
        ];
    }

    protected function failedValidation(Validator $validator): never
    {
        if ($this->expectsJson() || $this->is('api/*')) {
            throw new HttpResponseException(response()->json([
                'success' => false, 'message' => 'Vui lòng kiểm tra thông tin quản trị.',
                'errors' => $validator->errors()->messages(),
            ], 422));
        }

        throw (new ValidationException($validator))
            ->errorBag($this->errorBag)
            ->redirectTo($this->getRedirectUrl());
    }
}
