<?php

namespace App\Http\Controllers\ShopOwner;

use App\Models\Shop;
use App\Models\User;
use App\Services\Catalog\CatalogImport;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;

class CatalogImportController
{
    public function __invoke(Request $request, CatalogImport $import): JsonResponse|RedirectResponse
    {
        $shop = $request->attributes->get(Shop::class);
        abort_unless($shop instanceof Shop, 404);

        $request->validate(['file' => ['required', 'file', 'max:5120', 'extensions:csv,xlsx']]);
        $file = $request->file('file');
        if (! $file instanceof UploadedFile || ($path = $file->getRealPath()) === false) {
            throw ValidationException::withMessages(['file' => 'Không đọc được tệp tải lên.']);
        }

        $actor = $request->user();
        abort_unless($actor instanceof User, 403);
        $counts = $import->import($shop, $path, strtolower($file->getClientOriginalExtension()) === 'xlsx', $actor);
        if ($request->expectsJson()) {
            return response()->json($counts, 201);
        }

        Inertia::flash('toast', [
            'type' => 'success',
            'message' => "Đã tạo {$counts['products']} sản phẩm nháp và {$counts['variants']} biến thể.",
        ]);

        return to_route('shop-owner.products.import');
    }
}
