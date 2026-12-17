<?php

namespace App\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Trang công khai chỉ render khung; dữ liệu lấy từ /api/public/* phía client.
 * Storefront luôn dùng giao diện sáng, không theo cài đặt sáng/tối của tài khoản.
 */
class StorefrontController extends Controller
{
    /** Link cũ lọc ngay trên trang chủ (/?category=..., /?brand=...) chuyển sang /products, giữ nguyên query. */
    private const LEGACY_FILTERS = ['category', 'brand'];

    public function __invoke(Request $request): Response|RedirectResponse
    {
        if ($request->hasAny(self::LEGACY_FILTERS)) {
            return redirect()->route('products', $request->query(), 301);
        }

        return $this->render('welcome');
    }

    public function products(): Response
    {
        return $this->render('storefront/products');
    }

    /** Chi tiết sản phẩm (SCRUM-80); dữ liệu lấy từ /api/public/products/{slug}. */
    public function product(string $slug): Response
    {
        return $this->render('storefront/product', ['slug' => $slug]);
    }

    /** Kết quả tìm kiếm từ ô tìm kiếm trên header: /search?q=... (SCRUM-76). */
    public function search(): Response
    {
        return $this->render('storefront/search');
    }

    /** @param array<string, mixed> $props */
    private function render(string $component, array $props = []): Response
    {
        return Inertia::render($component, $props)->withViewData(['appearance' => 'light', 'lightOnly' => true]);
    }
}
