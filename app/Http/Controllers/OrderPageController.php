<?php

namespace App\Http\Controllers;

use App\Enums\OrderStatus;
use App\Http\Controllers\Api\Customer\OrderController;
use App\Models\User;
use App\Services\Orders\CustomerOrders;
use App\Services\Orders\OrderQueries;
use App\Services\Reviews\ProductReviews;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use stdClass;

/**
 * Trang "Đơn hàng của tôi" và chi tiết đơn (SCRUM-96). Nhận dữ liệu ban đầu làm props; hủy/xác nhận đi qua API.
 */
class OrderPageController extends Controller
{
    public function __construct(
        private readonly CustomerOrders $orders,
        private readonly ProductReviews $reviews,
        private readonly OrderQueries $purchases,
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
            'orders' => fn () => $this->listing($user, $status, $page),
            'status' => $status?->value,
            'updates' => fn () => $this->orders->recentUpdates($user),
            // Shop trả lời đánh giá của khách (SCRUM-98).
            'reviewUpdates' => fn () => $this->reviews->recentNotifications($user),
            'statuses' => array_map(fn (OrderStatus $case) => ['value' => $case->value, 'label' => $case->label()],
                OrderStatus::cases()),
        ]);
    }

    public function show(#[CurrentUser] User $user, string $order): Response|RedirectResponse
    {
        if ($this->purchases->query($user)->where('s.id', $order)->exists()) {
            return $this->render('storefront/order', ['order' => $this->purchases->find($user, $order)]);
        }
        // Old parent-order links remain usable without exposing a combined detail page.
        $shops = $this->purchases->query($user)->where('o.id', $order)->orderBy('s.id')->pluck('s.id');
        abort_if($shops->isEmpty(), 404);

        return $shops->count() === 1
            ? to_route('account.orders.show', ['order' => $shops->first()])
            : to_route('account.orders');
    }

    /** @return LengthAwarePaginator<int, stdClass> */
    private function listing(User $user, ?OrderStatus $status, int $page): LengthAwarePaginator
    {
        $orders = $this->purchases->listing($user, false, $status?->value, $page);

        return $page > $orders->lastPage()
            ? $this->purchases->listing($user, false, $status?->value, $orders->lastPage())
            : $orders;
    }

    /** @param array<string, mixed> $props */
    private function render(string $component, array $props): Response
    {
        return Inertia::render($component, $props)->withViewData(['appearance' => 'light', 'lightOnly' => true]);
    }
}
