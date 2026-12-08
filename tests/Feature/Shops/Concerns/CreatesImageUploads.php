<?php

namespace Tests\Feature\Shops\Concerns;

use Illuminate\Http\UploadedFile;

/**
 * Tạo file upload thật trên đĩa cho test.
 *
 * Khác với UploadedFile::fake() (đoán loại file theo TÊN file), file tạo ở đây được nhận diện
 * theo NỘI DUNG, giống hệt khi người dùng upload qua trình duyệt.
 */
trait CreatesImageUploads
{
    /** Ảnh PNG 1x1 hợp lệ (không cần extension GD để tạo ảnh giả). */
    protected static string $png1x1 = 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNkYPhfDwAChwGA60e6kgAAAABJRU5ErkJggg==';

    /** @var list<string> */
    private array $tempUploadFiles = [];

    /**
     * Laravel tự gọi hàm này khi test kết thúc (quy ước tearDown + tên trait).
     */
    protected function tearDownCreatesImageUploads(): void
    {
        foreach ($this->tempUploadFiles as $path) {
            @unlink($path);
        }

        $this->tempUploadFiles = [];
    }

    protected function uploaded(string $name, string $content): UploadedFile
    {
        $path = (string) tempnam(sys_get_temp_dir(), 'shop-upload-');
        file_put_contents($path, $content);
        $this->tempUploadFiles[] = $path;

        return new UploadedFile($path, $name, null, null, true);
    }

    protected function png(string $name = 'logo.png'): UploadedFile
    {
        return $this->uploaded($name, (string) base64_decode(self::$png1x1));
    }
}
