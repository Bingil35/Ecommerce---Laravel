<?php

namespace App\Services\Catalog;

use App\Enums\CatalogSection;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Throwable;

class CatalogContent
{
    /** @param array<string, mixed> $data */
    public function save(CatalogSection $section, ?string $id, array $data, ?UploadedFile $image): void
    {
        $path = $image?->store('catalog/'.$section->value, 'public');
        if ($path === false) {
            throw ValidationException::withMessages(['image' => 'Không lưu được ảnh.']);
        }
        if ($path !== null) {
            $data['image_url'] = '/storage/'.$path;
        }
        $data = $section->columns($data);

        try {
            $previous = DB::transaction(function () use ($section, $id, $data) {
                if ($section === CatalogSection::Categories) {
                    $this->checkParent($id, $data['parent_id'] ?? null);
                }
                $items = DB::table($section->table());
                $data['updated_at'] = now();
                if ($id === null) {
                    $items->insert([...$data, 'id' => (string) Str::uuid(), 'created_at' => now()]);

                    return null;
                }

                $current = $items->where('id', $id)->lockForUpdate()->firstOrFail();
                $items->update($data);

                return $section->image($current);
            }, 3);
        } catch (Throwable $e) {
            if ($path !== null) {
                Storage::disk('public')->delete($path);
            }
            if ($e instanceof UniqueConstraintViolationException) {
                throw ValidationException::withMessages(['slug' => 'Đường dẫn này đã được sử dụng.']);
            }
            throw $e;
        }

        if ($path !== null) {
            $this->removeImage($section, $previous);
        }
    }

    private function checkParent(?string $id, ?string $parent): void
    {
        if ($parent === null) {
            return;
        }

        // Khóa cây theo cùng thứ tự để hai lần chuyển nhánh đồng thời không tạo vòng lặp.
        $parents = DB::table('categories')->orderBy('id')->lockForUpdate()->pluck('parent_id', 'id');
        $visited = $id === null ? [] : [strtolower($id) => true];
        while ($parent !== null) {
            if (isset($visited[$parent]) || ! $parents->has($parent)) {
                throw ValidationException::withMessages(['parent_id' => 'Danh mục cha không hợp lệ hoặc tạo vòng lặp.']);
            }
            $visited[$parent] = true;
            $parent = $parents->get($parent);
        }
    }

    public function delete(CatalogSection $section, string $id): void
    {
        $image = DB::transaction(function () use ($section, $id) {
            $item = DB::table($section->table())->where('id', $id);
            $current = $item->lockForUpdate()->firstOrFail();
            if ($section === CatalogSection::Categories && DB::table('categories')->where('parent_id', $id)->exists()) {
                throw ValidationException::withMessages(['item' => 'Hãy chuyển hoặc xóa danh mục con trước.']);
            }
            $column = match ($section) {
                CatalogSection::Categories => 'category_id',
                CatalogSection::Brands => 'brand_id',
                default => null,
            };
            if ($column && DB::table('products')->where($column, $id)->exists()) {
                throw ValidationException::withMessages(['item' => 'Mục này đang được sản phẩm sử dụng. Bạn có thể tạm ẩn mục này.']);
            }
            $item->delete();

            return $section->image($current);
        });

        $this->removeImage($section, $image);
    }

    private function removeImage(CatalogSection $section, ?string $url): void
    {
        $prefix = '/storage/catalog/'.$section->value.'/';
        if ($url && str_starts_with($url, $prefix) && preg_match('/^[a-zA-Z0-9]{40}\.[a-z]+$/D', substr($url, strlen($prefix)))) {
            Storage::disk('public')->delete(Str::after($url, '/storage/'));
        }
    }
}
