<?php

namespace App\Http\Requests\Shop;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\File;

/**
 * Tải logo hoặc ảnh bìa cửa hàng (multipart: file + kind), giống shopApi.uploadImage của frontend.
 * Loại file được nhận diện theo nội dung, không theo đuôi tên file.
 */
class UploadShopImageRequest extends FormRequest
{
    /** Dung lượng tối đa của ảnh cửa hàng, tính theo KB (5 MB, giống bản Spring). */
    public const MAX_KILOBYTES = 5 * 1024;

    /** Các định dạng ảnh được nhận, khớp với accept="image/jpeg,image/png,image/webp,image/gif" ở frontend. */
    public const ALLOWED_TYPES = ['jpg', 'jpeg', 'png', 'gif', 'webp'];

    /**
     * Quyền sửa cửa hàng do ShopPolicy kiểm tra ở controller.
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
            'file' => ['required', File::types(self::ALLOWED_TYPES)->max(self::MAX_KILOBYTES)],
            'kind' => ['required', 'string', Rule::in(['logo', 'banner'])],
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
            'file.required' => 'File không được để trống.',
            // PHP từ chối file trước khi tới bước kiểm tra dung lượng (upload_max_filesize mặc định chỉ 2 MB).
            'file.uploaded' => 'Không tải được ảnh lên. Ảnh có thể vượt giới hạn của máy chủ, vui lòng chọn ảnh nhỏ hơn.',
            'file.mimes' => 'Chỉ chấp nhận file ảnh JPG, PNG, GIF hoặc WEBP.',
            'file.max' => 'Ảnh cửa hàng tối đa 5 MB.',
            'kind.required' => 'Loại ảnh cửa hàng không hợp lệ.',
            'kind.in' => 'Loại ảnh cửa hàng không hợp lệ.',
        ];
    }

    public function imageFile(): UploadedFile
    {
        /** @var UploadedFile $file */
        $file = $this->file('file');

        return $file;
    }

    /**
     * @return 'logo'|'banner'
     */
    public function imageKind(): string
    {
        return $this->validated('kind') === 'banner' ? 'banner' : 'logo';
    }
}
