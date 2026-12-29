<?php

namespace App\Http\Requests\Reviews;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class ReplyReviewRequest extends FormRequest
{
    public function authorize(): bool
    {
        // Middleware xác định shop của chủ shop; service chỉ tìm đánh giá thuộc shop đó.
        return true;
    }

    protected function prepareForValidation(): void
    {
        if (is_string($this->input('content'))) {
            $this->merge(['content' => trim($this->input('content'))]);
        }
    }

    /** @return array<string, ValidationRule|array<mixed>|string> */
    public function rules(): array
    {
        return ['content' => ['required', 'string', 'min:2', 'max:'.StoreReviewRequest::CONTENT_MAX]];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'content.required' => 'Vui lòng nhập nội dung trả lời.',
            'content.min' => 'Nội dung trả lời quá ngắn.',
            'content.max' => 'Nội dung trả lời tối đa '.StoreReviewRequest::CONTENT_MAX.' ký tự.',
        ];
    }

    public function content(): string
    {
        return (string) $this->validated('content');
    }
}
