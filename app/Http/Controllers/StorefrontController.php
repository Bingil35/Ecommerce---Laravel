<?php

namespace App\Http\Controllers;

use Inertia\Inertia;
use Inertia\Response;

/**
 * Trang công khai chỉ render khung; dữ liệu lấy từ /api/public/* phía client.
 * Storefront luôn dùng giao diện sáng, không theo cài đặt sáng/tối của tài khoản.
 */
class StorefrontController extends Controller
{
    public function __invoke(): Response
    {
        return $this->render('welcome');
    }

    public function products(): Response
    {
        return $this->render('storefront/products');
    }

    private function render(string $component): Response
    {
        return Inertia::render($component)->withViewData(['appearance' => 'light', 'lightOnly' => true]);
    }
}
