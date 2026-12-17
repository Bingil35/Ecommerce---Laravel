<?php

namespace App\Services\Catalog;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class ProductMedia
{
    /**
     * @param  list<array{id?:string,upload?:int}>  $order
     * @param  list<UploadedFile>  $uploads
     * @param  list<string>  $created
     * @return array<array-key,string>
     */
    public function sync(string $product, array $order, array $uploads, ?int $cover, array &$created): array
    {
        $old = DB::table('product_media')->where('product_id', $product)->get()->keyBy('id');
        $hasImage = false;
        $coverId = null;
        foreach ($order as $position => $entry) {
            if (count($entry) !== 1) {
                throw ValidationException::withMessages(['media' => 'Mỗi mục phải là một tệp mới hoặc media hiện có.']);
            }
            if (isset($entry['id'])) {
                $row = $old->pull($entry['id']);
                abort_if($row === null, 404);
                $id = $row->id;
                $type = $row->media_type;
            } else {
                $index = $entry['upload'];
                $file = $uploads[$index] ?? null;
                if (! $file) {
                    throw ValidationException::withMessages(['media' => 'Thiếu tệp tải lên.']);
                }
                unset($uploads[$index]);
                $type = str_starts_with((string) $file->getMimeType(), 'video/') ? 'video' : 'image';
                if ($type === 'image' && ! @getimagesize($file->getPathname())) {
                    throw ValidationException::withMessages(['media' => 'Ảnh không hợp lệ.']);
                }
                $path = $file->store("products/$product", 'local');
                if (! $path) {
                    throw ValidationException::withMessages(['media' => 'Không lưu được media.']);
                }
                $created[] = $path;
                $id = (string) Str::uuid();
                DB::table('product_media')->insert([
                    'id' => $id, 'product_id' => $product, 'path' => $path, 'media_type' => $type,
                    'sort_order' => $position, 'created_at' => now(),
                ]);
            }
            $hasImage = $hasImage || $type === 'image';
            $isCover = $position === $cover && $type === 'image';
            $coverId = $isCover ? $id : $coverId;
            DB::table('product_media')->where('id', $id)->update(['sort_order' => $position, 'is_cover' => $isCover]);
        }
        if ($uploads || (($hasImage || $cover !== null) && $coverId === null)) {
            throw ValidationException::withMessages(['media' => 'Kiểm tra thứ tự tệp và chọn một ảnh đại diện hợp lệ.']);
        }
        DB::table('product_media')->whereIn('id', $old->keys())->delete();
        DB::table('products')->where('id', $product)->update([
            'thumbnail_url' => $coverId === null ? null : route('product-media', $coverId, false),
        ]);

        return $old->pluck('path')->all();
    }

    /** @param array<array-key,string> $paths */
    public function remove(array $paths): void
    {
        if ($paths !== []) {
            Storage::disk('local')->delete($paths);
        }
    }
}
