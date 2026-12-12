<?php

namespace App\Http\Controllers;

use App\Services\Catalog\ProductCatalog;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class ProductMediaController
{
    public function __invoke(Request $request, string $media, ProductCatalog $catalog): BinaryFileResponse
    {
        $file = DB::table('product_media as m')->join('products as p', 'p.id', '=', 'm.product_id')
            ->where('m.id', $media)->firstOrFail(['m.path', 'm.product_id', 'p.shop_id']);
        $user = $request->user();
        $privileged = $user && $user->isActive() && $user->hasVerifiedEmail()
            && ($user->hasRole('ADMIN') || ($user->hasRole('SHOP_OWNER') && $user->shop?->id === $file->shop_id
                && ! $user->shop->status->isRestricted()));
        abort_unless($privileged || $catalog->visible($file->product_id), 404);

        $path = Storage::disk('local')->path($file->path);
        abort_unless(is_file($path), 404);

        return new BinaryFileResponse($path, headers: [
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ], public: false, contentDisposition: 'inline');
    }
}
