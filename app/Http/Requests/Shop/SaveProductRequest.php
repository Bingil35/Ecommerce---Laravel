<?php

namespace App\Http\Requests\Shop;

use App\Services\Inventory\Stock;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\File;
use Illuminate\Validation\ValidationException;

class SaveProductRequest extends FormRequest
{
    public const MAX_FILE_KB = 20480;

    protected function prepareForValidation(): void
    {
        // Multipart không giữ mảng trống và có thể vượt max_input_vars khi nhiều tổ hợp.
        if ($this->has('payload')) {
            $payload = $this->input('payload');
            $data = is_string($payload) ? json_decode($payload, true, 12) : null;
            if (! is_array($data)) {
                throw ValidationException::withMessages(['payload' => 'Dữ liệu sản phẩm không hợp lệ.']);
            }
            $this->merge($data);
        }
        if (! $this->filled('slug') && is_string($this->input('name'))) {
            $this->merge(['slug' => Str::slug($this->input('name'))]);
        }
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        $money = ['numeric', 'regex:/\A[0-9]{1,12}(?:\.[0-9]{1,2})?\z/'];

        return [
            'name' => ['required', 'string', 'max:255', 'regex:/\S/u'],
            'slug' => ['required', 'string', 'max:255', 'regex:/\A[a-z0-9]+(?:-[a-z0-9]+)*\z/'],
            'description' => ['nullable', 'string', 'max:10000'],
            'category_id' => ['nullable', 'uuid'],
            'revision' => [$this->isMethod('put') ? 'required' : 'nullable', 'integer', 'min:1'],
            'status' => ['required', 'in:DRAFT,PENDING'],
            'options' => ['present', 'array', 'list', 'max:10'],
            'options.*' => ['array:name,values'],
            'options.*.name' => ['required', 'string', 'max:80', 'regex:/\S/u'],
            'options.*.values' => ['required', 'array', 'list', 'max:1000'],
            'options.*.values.*' => ['required', 'string', 'max:80', 'regex:/\S/u'],
            'variants' => ['required', 'array', 'list', 'max:1000'],
            'variants.*' => ['array:id,sku,price,compare_at_price,values,status,stock'],
            'variants.*.id' => ['nullable', 'uuid', 'distinct:ignore_case'],
            'variants.*.sku' => ['required', 'string', 'max:255', 'regex:/\A[A-Za-z0-9][A-Za-z0-9_-]*\z/', 'distinct:ignore_case'],
            'variants.*.price' => ['required', ...$money, ...($this->input('status') === 'DRAFT' ? [] : ['gt:0'])],
            'variants.*.compare_at_price' => ['nullable', ...$money, 'gt:variants.*.price'],
            'variants.*.values' => ['present', 'array', 'list', 'max:10'],
            'variants.*.values.*' => ['required', 'string', 'max:80'],
            'variants.*.stock' => ['nullable', 'integer', 'min:0', 'max:'.Stock::MAX_QUANTITY],
            'variants.*.status' => ['required', 'in:ACTIVE,INACTIVE'],
            'media' => ['present', 'array', 'list', 'max:20'],
            'media.*' => ['array:id,upload'],
            'media.*.id' => ['sometimes', 'required', 'uuid', 'distinct:ignore_case'],
            'media.*.upload' => ['sometimes', 'required', 'integer', 'min:0', 'distinct'],
            'cover' => ['nullable', 'integer', 'min:0'],
            'uploads' => ['sometimes', 'array', 'list', 'max:20'],
            'uploads.*' => ['required', File::types(['jpg', 'jpeg', 'png', 'webp', 'gif', 'mp4', 'webm'])->max(self::MAX_FILE_KB)],
        ];
    }

    /** @return array<string,string> */
    public function messages(): array
    {
        return [
            'variants.required' => 'Cần ít nhất một biến thể.',
            'variants.*.sku.distinct' => 'SKU không được trùng trong cùng sản phẩm.',
            'variants.*.sku.regex' => 'SKU chỉ dùng chữ không dấu, số, dấu gạch ngang và gạch dưới.',
            'variants.*.price.regex' => 'Giá bán không được âm và có tối đa 2 chữ số thập phân.',
            'variants.*.price.gt' => 'Giá bán phải lớn hơn 0 khi gửi duyệt.',
            'variants.*.compare_at_price.*' => 'Giá so sánh phải lớn hơn giá bán và có tối đa 2 chữ số thập phân.',
            'slug.regex' => 'Đường dẫn chỉ dùng chữ thường không dấu, số và dấu gạch ngang.',
            'uploads.*.mimes' => 'Chỉ hỗ trợ ảnh JPG, PNG, WebP, GIF và video MP4, WebM.',
        ];
    }
}
