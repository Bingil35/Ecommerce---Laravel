<?php

namespace App\Http\Controllers\Api\Customer;

use App\Enums\OrderStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Orders\CancelSuborderRequest;
use App\Http\Responses\ApiResponse;
use App\Models\User;
use App\Services\Orders\CustomerOrders;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Đơn hàng của khách (SCRUM-95): /api/customer/orders...
 */
class OrderController extends Controller
{
    public function __construct(private readonly CustomerOrders $orders) {}

    public function index(Request $request, #[CurrentUser] User $user): JsonResponse
    {
        [$status, $page] = self::filters($request);

        return ApiResponse::success('Lấy danh sách đơn hàng thành công.', $this->orders->list($user, $status, $page));
    }

    public function show(#[CurrentUser] User $user, string $order): JsonResponse
    {
        return ApiResponse::success('Lấy chi tiết đơn hàng thành công.', $this->orders->detail($user, $order));
    }

    public function cancel(CancelSuborderRequest $request, #[CurrentUser] User $user, string $suborder): JsonResponse
    {
        return ApiResponse::success('Đã hủy đơn hàng.', $this->orders->cancel($user, $suborder, $request->reason()));
    }

    public function confirmReceived(#[CurrentUser] User $user, string $suborder): JsonResponse
    {
        return ApiResponse::success('Đã xác nhận nhận hàng.', $this->orders->confirmReceived($user, $suborder));
    }

    /**
     * Bộ lọc danh sách dùng chung cho API và trang: ?status=PENDING&page=2.
     *
     * @return array{0: OrderStatus|null, 1: int}
     */
    public static function filters(Request $request): array
    {
        $data = $request->validate([
            'status' => ['nullable', 'string', Rule::enum(OrderStatus::class)],
            'page' => ['nullable', 'integer', 'min:1', 'max:100000'],
        ], [
            'status.enum' => 'Trạng thái đơn hàng không hợp lệ.',
            'page.integer' => 'Số trang không hợp lệ.',
            'page.min' => 'Số trang không hợp lệ.',
            'page.max' => 'Số trang không hợp lệ.',
        ]);

        return [isset($data['status']) ? OrderStatus::from($data['status']) : null, (int) ($data['page'] ?? 1)];
    }
}
