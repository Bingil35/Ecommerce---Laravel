<?php

namespace App\Http\Controllers;

use App\Enums\OrderStatus;
use App\Http\Controllers\Api\Customer\OrderController;
use App\Models\User;
use App\Services\Orders\CustomerOrders;
use App\Services\Reviews\ProductReviews;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Trang "Đơn hàng của tôi" và chi tiết đơn (SCRUM-96). Nhận dữ liệu ban đầu làm props; hủy/xác nhận đi qua API.
 */
class OrderPageController extends Controller
{
    public function __construct(
        private readonly CustomerOrders $orders,
        private readonly ProductReviews $reviews,
    ) {}

    public function index(Request $request, #[CurrentUser] User $user): Response
    {
        try {
            [$status, $page] = OrderController::filters($request);
        } catch (ValidationException) {
            // Tham số sửa tay sai: về danh sách đầy đủ thay vì báo lỗi.
            [$status, $page] = [null, 1];
        }

        return $this->render('storefront/orders', [
            'orders' => $this->orders->list($user, $status, $page),
            'status' => $status?->value,
            'updates' => $this->orders->recentUpdates($user),
            // Shop trả lời đánh giá của khách (SCRUM-98).
            'reviewUpdates' => $this->reviews->recentNotifications($user),
            'statuses' => array_map(fn (OrderStatus $case) => ['value' => $case->value, 'label' => $case->label()],
                OrderStatus::cases()),
        ]);
    }

    public function show(#[CurrentUser] User $user, string $order): Response
    {
        return $this->render('storefront/order', ['order' => $this->orders->detail($user, $order)]);
    }

    /** @param array<string, mixed> $props */
    private function render(string $component, array $props): Response
    {
        return Inertia::render($component, $props)->withViewData(['appearance' => 'light', 'lightOnly' => true]);
    }
}
