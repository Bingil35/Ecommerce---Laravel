<?php

namespace App\Http\Controllers;

use App\Services\Catalog\ProductCatalog;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\Response as HttpResponse;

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

    public function flashSales(): Response
    {
        return $this->render('storefront/flash-sales');
    }

    /**
     * Chi tiết sản phẩm (SCRUM-80); dữ liệu lấy từ /api/public/products/{slug}.
     * Sản phẩm không tồn tại hoặc không còn bán trả 404 ngay (cùng điều kiện với API), vẫn render trang báo lỗi.
     */
    public function product(Request $request, string $slug, ProductCatalog $catalog): Response|HttpResponse
    {
        $page = $this->render('storefront/product', ['slug' => $slug]);

        if ($catalog->listed()->where('products.slug', $slug)->exists()) {
            return $page;
        }

        return $page->toResponse($request)->setStatusCode(404);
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
