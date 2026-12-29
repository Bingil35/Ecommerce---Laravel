<?php

namespace App\Http\Controllers;

use App\Http\Responses\ApiResponse;
use App\Models\User;
use App\Services\Cart\CustomerCart;
use App\Services\Catalog\ProductCatalog;
use App\Services\Orders\Checkout;
use App\Services\Orders\CustomerOrders;
use App\Services\Orders\CustomerReviews;
use App\Services\Orders\OrderLifecycle;
use App\Services\Orders\OrderQueries;
use App\Services\Reviews\ProductReviews;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class OrdersController
{
    private function user(Request $request): User
    {
        $user = $request->user();
        abort_unless($user instanceof User, 403);

        return $user;
    }

    public function checkoutPage(Request $request, CustomerCart $cart): Response
    {
        $user = $this->user($request);

        return Inertia::render('storefront/checkout', ['cart' => $cart->show($user),
            'addresses' => DB::table('useraddresses')->where('user_id', $user->id)->orderByDesc('is_default')->get()]);
    }

    public function page(Request $request): Response
    {
        return str_starts_with($request->path(), 'manage/')
            ? Inertia::render('orders/index', ['management' => true])
            : Inertia::render('storefront/orders', [
                'updates' => app(CustomerOrders::class)->recentUpdates($this->user($request)),
                'reviewUpdates' => app(ProductReviews::class)->recentNotifications($this->user($request)),
            ])->withViewData(['appearance' => 'light', 'lightOnly' => true]);
    }

    public function index(Request $request, OrderQueries $orders): JsonResponse
    {
        $input = $request->validate(['status' => ['nullable', 'in:PENDING,CONFIRMED,SHIPPING,COMPLETED,CANCELLED,RETURNED']]);

        return ApiResponse::success('Danh sách đơn hàng.', $orders->listing($this->user($request), str_contains($request->path(), '/manage/'), $input['status'] ?? null));
    }

    public function detailPage(Request $request, string $suborder, OrderQueries $orders): Response
    {
        $orders->query($this->user($request))->where('s.id', $suborder)->firstOrFail();

        return Inertia::render('storefront/order-detail', ['suborderId' => $suborder])
            ->withViewData(['appearance' => 'light', 'lightOnly' => true]);
    }

    public function show(Request $request, string $suborder, OrderQueries $orders): JsonResponse
    {
        return ApiResponse::success('Chi tiết đơn hàng.', $orders->find($this->user($request), $suborder));
    }

    public function image(Request $request, string $suborder, string $line, OrderQueries $orders): BinaryFileResponse
    {
        $orders->query($this->user($request))->where('s.id', $suborder)->firstOrFail();
        $media = DB::table('orderdetails as l')->join('product_variants as v', 'v.id', '=', 'l.variant_id')
            ->join('product_media as m', 'm.product_id', '=', 'l.product_id')
            ->where('l.suborder_id', $suborder)->where('l.id', $line)->where('m.media_type', 'image')
            ->orderByRaw('CASE WHEN m.id = v.primary_media_id THEN 0 WHEN m.is_cover = 1 THEN 1 ELSE 2 END')
            ->orderBy('m.sort_order')->first(['m.path']);
        abort_if($media === null, 404);
        $path = Storage::disk('local')->path($media->path);
        abort_unless(is_file($path), 404);

        return new BinaryFileResponse($path, headers: ['Cache-Control' => 'private, no-store', 'X-Content-Type-Options' => 'nosniff'], public: false, contentDisposition: 'inline');
    }

    public function quote(Request $request, Checkout $checkout): JsonResponse
    {
        $input = $request->validate(['addressId' => ['required', 'uuid'], 'itemIds' => ['required', 'array', 'min:1', 'max:100'],
            'itemIds.*' => ['required', 'uuid', 'distinct'], 'couponIds' => ['sometimes', 'array', 'max:100'], 'couponIds.*' => ['nullable', 'uuid'],
            'points' => ['sometimes', 'integer', 'min:0', 'max:1000000000']]);

        return ApiResponse::success('Báo giá có hiệu lực 10 phút.', $checkout->quote($this->user($request), $input));
    }

    public function place(Request $request, Checkout $checkout): JsonResponse
    {
        $input = $request->validate(['quoteId' => ['required', 'uuid']]);
        $key = $request->header('Idempotency-Key', '');
        abort_unless(preg_match('/\A[A-Za-z0-9_-]{8,100}\z/', $key) === 1, 422, 'Cần Idempotency-Key dài 8–100 ký tự.');

        return ApiResponse::success('Đặt hàng thành công.', $checkout->place($this->user($request), $input['quoteId'], $key), 201);
    }

    public function transition(Request $request, string $suborder, OrderLifecycle $lifecycle): JsonResponse
    {
        $input = $request->validate(['status' => ['required', 'in:CONFIRMED,SHIPPING,COMPLETED,CANCELLED,RETURNED']]);
        $lifecycle->transition($this->user($request), $suborder, $input['status']);

        return ApiResponse::success('Đã cập nhật đơn hàng.');
    }

    public function review(Request $request, string $suborder, CustomerReviews $reviews): JsonResponse
    {
        $input = $request->validate(['productId' => ['required', 'uuid'], 'rating' => ['required', 'integer', 'between:1,5'], 'body' => ['required', 'string', 'min:5', 'max:2000']]);
        $id = $reviews->submit($this->user($request), $suborder, $input['productId'], (int) $input['rating'], $input['body']);

        return ApiResponse::success('Đánh giá đang chờ duyệt.', ['id' => $id], 201);
    }

    public function reviews(Request $request): JsonResponse
    {
        abort_unless($this->user($request)->hasRole('ADMIN'), 403);

        return ApiResponse::success('Đánh giá của khách hàng.', DB::table('productreviews')->orderByDesc('created_at')->orderBy('id')->paginate(20, ['*', 'content as body']));
    }

    public function moderate(Request $request, string $review, CustomerReviews $reviews): JsonResponse
    {
        $input = $request->validate(['status' => ['required', 'in:APPROVED,REJECTED'], 'note' => ['nullable', 'string', 'max:1000']]);
        $reviews->moderate($this->user($request), $review, $input['status'], $input['note'] ?? null);

        return ApiResponse::success('Đã duyệt đánh giá.');
    }

    public function publicReviews(string $product): JsonResponse
    {
        abort_unless(app(ProductCatalog::class)->visible($product), 404);

        return ApiResponse::success('Đánh giá đã duyệt.', DB::table('productreviews')->where('product_id', $product)->where('status', 'APPROVED')
            ->orderByDesc('created_at')->orderBy('id')->paginate(20, ['id', 'rating', 'content as body', 'created_at']));
    }
}
