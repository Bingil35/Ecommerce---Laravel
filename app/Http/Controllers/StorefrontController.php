<?php

namespace App\Http\Controllers;

use Inertia\Inertia;
use Inertia\Response;

/**
 * Trang công khai chỉ render khung; dữ liệu lấy từ /api/public/* phía client.
 */
class StorefrontController extends Controller
{
    public function __invoke(): Response
    {
        return Inertia::render('welcome');
    }

    public function products(): Response
    {
        return Inertia::render('storefront/products');
    }
}
