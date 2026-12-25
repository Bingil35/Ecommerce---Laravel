<?php

namespace App\Http\Controllers;

use App\Http\Responses\ApiResponse;
use App\Models\User;
use App\Services\Cart\CustomerCart;
use App\Services\Catalog\ProductCatalog;
use App\Services\Orders\Checkout;
use App\Services\Orders\CustomerReviews;
use App\Services\Orders\OrderLifecycle;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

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
        return Inertia::render('orders/index', ['management' => str_starts_with($request->path(), 'manage/')]);
    }

    public function index(Request $request): JsonResponse
    {
        $user = $this->user($request);
        $manage = str_contains($request->path(), '/manage/');
        $query = DB::table('suborders as s')->join('orders as o', 'o.id', '=', 's.order_id')->join('shops as sh', 'sh.id', '=', 's.shop_id');
        if ($manage) {
            abort_unless($user->hasRole('ADMIN', 'SHOP_OWNER'), 403);
            if (! $user->hasRole('ADMIN')) {
                $query->where('sh.owner_user_id', $user->id);
            }
        } else {
            $query->where('o.user_id', $user->id);
        }
        $orders = $query->select('s.*', 'o.address', 'o.payment_method', 'sh.shop_name')->orderByDesc('s.created_at')->orderBy('s.id')->paginate(20);
        $orders->getCollection()->transform(function ($sub) {
            $sub->address = json_decode($sub->address, true, flags: JSON_THROW_ON_ERROR);
            $sub->lines = DB::table('order_lines')->where('suborder_id', $sub->id)->get();
            $sub->reviews = DB::table('customer_reviews')->where('suborder_id', $sub->id)->get(['product_id', 'status']);

            return $sub;
        });

        return ApiResponse::success('Danh sách đơn hàng.', $orders);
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

        return ApiResponse::success('Đánh giá của khách hàng.', DB::table('customer_reviews')->orderByDesc('created_at')->orderBy('id')->paginate(20));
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

        return ApiResponse::success('Đánh giá đã duyệt.', DB::table('customer_reviews')->where('product_id', $product)->where('status', 'APPROVED')
            ->orderByDesc('created_at')->orderBy('id')->paginate(20, ['id', 'rating', 'body', 'created_at']));
    }
}
