<?php

namespace App\Http\Requests\Admin;

use App\Enums\CatalogSection;
use App\Support\UploadLimit;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\File;

class SaveCatalogItem extends FormRequest
{
    protected function prepareForValidation(): void
    {
        if (! $this->filled('slug') && is_string($this->input('name'))) {
            $this->merge(['slug' => Str::slug($this->input('name'))]);
        }
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        /** @var CatalogSection $section */
        $section = $this->route('section');
        $rules = [
            'name' => ['required', 'string', 'max:255'],
            'status' => ['required', Rule::in(['ACTIVE', 'INACTIVE'])],
            'sort_order' => ['required', 'integer', 'between:0,32767'],
        ];

        if ($section === CatalogSection::Categories) {
            $rules['parent_id'] = ['nullable', 'uuid', 'lowercase', 'exists:categories,id'];
        }
        if ($section !== CatalogSection::Banners) {
            $rules['slug'] = ['required', 'string', 'max:255', 'regex:/\A[a-z0-9]+(?:-[a-z0-9]+)*\z/',
                Rule::unique($section->table())->ignore($this->route('id'))];
        }
        if ($section !== CatalogSection::Tags) {
            $rules['image'] = [
                $section === CatalogSection::Banners && $this->isMethod('post') ? 'required' : 'nullable',
                File::types(['jpg', 'jpeg', 'png', 'webp', 'gif'])->max(UploadLimit::catalogKiB()),
                'dimensions:min_width=1,min_height=1',
            ];
        }

        return $rules;
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'slug.unique' => 'Đường dẫn này đã được sử dụng.',
            'slug.regex' => 'Chỉ dùng chữ thường không dấu, chữ số và dấu gạch nối.',
            'image.required' => 'Hãy chọn ảnh cho banner.',
            'image.dimensions' => 'Tệp phải là ảnh hợp lệ.',
            'image.mimes' => 'Chỉ chấp nhận ảnh JPG, PNG, GIF hoặc WebP.',
            'image.max' => 'Ảnh tối đa :max KiB.',
        ];
    }
}
