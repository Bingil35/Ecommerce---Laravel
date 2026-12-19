<?php

namespace App\Http\Controllers\ShopOwner;

use App\Enums\OrderStatus;
use App\Http\Responses\ApiResponse;
use App\Models\Shop;
use App\Models\User;
use App\Services\Orders\ShopOrders;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class OrderController
{
    public function __construct(private readonly ShopOrders $orders) {}

    public function index(Request $request): JsonResponse|RedirectResponse|Response
    {
        $shop = $this->shop($request);
        $input = $request->validate([
            'status' => ['nullable', Rule::enum(OrderStatus::class)],
            'search' => ['nullable', 'string', 'max:80'],
            'page' => ['sometimes', 'integer', 'min:1'],
        ]);
        $status = OrderStatus::tryFrom($input['status'] ?? '');
        $search = trim($input['search'] ?? '');
        $orders = $this->orders->list($shop, $status, $search);

        if ($request->routeIs('api.*')) {
            return ApiResponse::success('Đã tải đơn hàng của shop.', $orders);
        }
        if ($orders->currentPage() > $orders->lastPage()) {
            return redirect()->to($orders->url($orders->lastPage()));
        }

        return Inertia::render('shop-owner/orders', [
            'shopName' => $shop->shop_name,
            'orders' => $orders,
            'filters' => ['status' => $status?->value, 'search' => $search],
            'statuses' => array_map(fn (OrderStatus $case) => ['value' => $case->value, 'label' => $case->label()], OrderStatus::cases()),
        ]);
    }

    public function show(Request $request, string $suborder): JsonResponse|Response
    {
        $shop = $this->shop($request);
        $detail = $this->orders->detail($shop, $suborder);

        return $request->routeIs('api.*')
            ? ApiResponse::success('Đã tải chi tiết đơn hàng.', $detail)
            : Inertia::render('shop-owner/order', ['shopName' => $shop->shop_name, 'order' => $detail]);
    }

    public function update(Request $request, #[CurrentUser] User $user, string $suborder): JsonResponse
    {
        $shop = $this->shop($request);
        $input = $request->validate(['status' => ['required', Rule::enum(OrderStatus::class)]]);

        return ApiResponse::success('Đã cập nhật trạng thái đơn hàng.',
            $this->orders->changeStatus($shop, $user, $suborder, OrderStatus::from($input['status'])));
    }

    private function shop(Request $request): Shop
    {
        $shop = $request->attributes->get(Shop::class);
        abort_unless($shop instanceof Shop, 404);
        abort_if($shop->status->isRestricted(), 403);

        return $shop;
    }
}
