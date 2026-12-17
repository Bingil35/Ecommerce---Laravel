<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class ProductLabelsController extends Controller
{
    public function __invoke(Request $request, string $product): RedirectResponse
    {
        $data = $request->validate([
            'brand_id' => ['sometimes', 'nullable', 'uuid'],
            'tag_ids' => ['present', 'array', 'list'],
            'tag_ids.*' => ['required', 'uuid', 'distinct:ignore_case'],
            'original_brand_id' => ['present', 'nullable', 'uuid'],
            'original_tag_ids' => ['present', 'array', 'list'],
            'original_tag_ids.*' => ['required', 'uuid', 'distinct:ignore_case'],
        ]);

        DB::transaction(function () use ($product, $data) {
            if (isset($data['brand_id']) && ! DB::table('brands')->where('id', $data['brand_id'])->sharedLock()->first()) {
                throw ValidationException::withMessages(['brand_id' => 'Thương hiệu không còn tồn tại.']);
            }
            $tags = DB::table('product_tags')->whereIn('id', $data['tag_ids'])->sharedLock()->pluck('id');
            if ($tags->count() !== count($data['tag_ids'])) {
                throw ValidationException::withMessages(['tag_ids' => 'Có nhãn không còn tồn tại. Hãy tải lại trang.']);
            }

            $products = DB::table('products')->where('id', $product)->where('status', '<>', 'ARCHIVED');
            $current = $products->lockForUpdate()->firstOrFail();
            $mappings = DB::table('product_tag_mappings')->where('product_id', $product);
            // Use a current read on MySQL rather than an earlier transaction snapshot.
            $currentTagIds = (clone $mappings)->lockForUpdate()->pluck('tag_id')->all();
            $originalTagIds = $data['original_tag_ids'];
            sort($currentTagIds, SORT_STRING);
            sort($originalTagIds, SORT_STRING);

            if ($current->brand_id !== $data['original_brand_id'] || $currentTagIds !== $originalTagIds) {
                throw ValidationException::withMessages([
                    'original_tag_ids' => 'Phân loại sản phẩm đã thay đổi. Hãy đóng và mở lại biểu mẫu để sửa trên dữ liệu mới nhất.',
                ]);
            }

            $updates = array_intersect_key($data, ['brand_id' => null]);
            $products->update([...$updates, 'updated_at' => now()]);
            $mappings->delete();
            DB::table('product_tag_mappings')->insert($tags->map(
                fn (string $tag) => ['id' => (string) Str::uuid(), 'product_id' => $product, 'tag_id' => $tag],
            )->all());
        }, 3);

        return back();
    }
}
