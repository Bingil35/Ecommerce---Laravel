<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class ProductLabelsController extends Controller
{
    public function __invoke(Request $request, string $product): RedirectResponse
    {
        $data = $request->validate([
            'brand_id' => ['sometimes', 'nullable', 'uuid'],
            'tag_ids' => ['present', 'array', 'list'],
            'tag_ids.*' => ['required', 'uuid', 'distinct:ignore_case'],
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
            $products->lockForUpdate()->firstOrFail();
            if (array_key_exists('brand_id', $data)) {
                $products->update(['brand_id' => $data['brand_id'], 'updated_at' => now()]);
            }
            DB::table('product_tag_mappings')->where('product_id', $product)->delete();
            DB::table('product_tag_mappings')->insert($tags->map(
                fn (string $tag) => ['product_id' => $product, 'product_tag_id' => $tag],
            )->all());
        });

        return back();
    }
}
