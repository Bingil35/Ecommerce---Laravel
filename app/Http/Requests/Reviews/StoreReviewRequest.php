<?php

namespace App\Http\Requests\Reviews;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class StoreReviewRequest extends FormRequest
{
    public const CONTENT_MAX = 1000;

    public function authorize(): bool
    {
        // Service chỉ tìm dòng hàng trong đơn của người đang đăng nhập.
        return true;
    }

    protected function prepareForValidation(): void
    {
        $content = $this->input('content');
        if (is_string($content)) {
            // Nhận xét có thể bỏ trống (chỉ chấm sao); chuỗi toàn khoảng trắng coi như không viết.
            $content = trim($content);
            $this->merge(['content' => $content === '' ? null : $content]);
        }
    }

    /** @return array<string, ValidationRule|array<mixed>|string> */
    public function rules(): array
    {
        return [
            'suborderId' => ['required', 'string', 'uuid'],
            'variantId' => ['required', 'string', 'uuid'],
            'rating' => ['required', 'integer', 'between:1,5'],
            'content' => ['nullable', 'string', 'max:'.self::CONTENT_MAX],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'suborderId.required' => 'Thiếu đơn hàng cần đánh giá.',
            'suborderId.uuid' => 'Đơn hàng không hợp lệ.',
            'variantId.required' => 'Thiếu sản phẩm cần đánh giá.',
            'variantId.uuid' => 'Sản phẩm không hợp lệ.',
            'rating.required' => 'Vui lòng chọn số sao.',
            'rating.integer' => 'Số sao phải từ 1 đến 5.',
            'rating.between' => 'Số sao phải từ 1 đến 5.',
            'content.max' => 'Nhận xét tối đa '.self::CONTENT_MAX.' ký tự.',
        ];
    }

    public function content(): ?string
    {
        $content = $this->validated('content');

        return is_string($content) ? $content : null;
    }
}
