<?php

namespace App\Services\Orders;

use App\Enums\OrderStatus;
use App\Events\SuborderTransitioned;
use App\Models\User;
use App\Services\Admin\ModerationNotifications;
use App\Services\Inventory\Stock;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use stdClass;

/**
 * Đơn hàng của khách (SCRUM-95): danh sách, chi tiết, lịch sử trạng thái, tự hủy và xác nhận đã nhận.
 *
 * Mọi truy vấn đều lọc theo orders.user_id của người đang đăng nhập; đơn của người khác trả 404.
 * Tồn kho: đặt hàng chỉ giữ hàng; hủy thì trả lại phần giữ; khách xác nhận đã nhận thì trừ hẳn tồn.
 *
 * @phpstan-type OrderItem array{productName: string, variantId: string|null, productSlug: string|null, thumbnailUrl: string|null, sku: string|null, price: string, quantity: int, lineTotal: string}
 * @phpstan-type HistoryEntry array{oldStatus: mixed, newStatus: string, newStatusLabel: string, note: mixed, actor: string, createdAt: string|null}
 */
class CustomerOrders
{
    public const PER_PAGE = 10;

    public function __construct(
        private Stock $stock,
        private CancellationAudit $audit,
        private ModerationNotifications $notifications,
    ) {}

    /** @return list<array{id: string, orderId: string, title: string, content: string, createdAt: string|null}> */
    public function recentUpdates(User $user): array
    {
        $updates = DB::table('notifications as n')
            ->leftJoin('suborders as target', fn ($join) => $join->on('target.id', '=', 'n.reference_id')->where('n.reference_type', 'SUBORDER'))
            ->join('orders as o', 'o.id', '=', DB::raw("CASE WHEN n.reference_type = 'SUBORDER' THEN target.order_id ELSE n.reference_id END"))
            ->leftJoin('notification_sequences as seq', 'seq.notification_id', '=', 'n.id')
            ->whereIn('n.reference_type', ['ORDER', 'SUBORDER'])->where('n.user_id', $user->id)->where('o.user_id', $user->id)
            ->orderByDesc('n.created_at')->orderByRaw('COALESCE(seq.id, 0) DESC')->orderByDesc('n.id')->limit(5)
            ->get(['n.id', 'n.reference_id', 'n.title', 'n.content', 'n.created_at'])
            ->map(fn (stdClass $row) => [
                'id' => (string) $row->id,
                'orderId' => (string) $row->reference_id,
                'title' => (string) $row->title,
                'content' => (string) $row->content,
                'createdAt' => $this->time($row->created_at),
            ])->all();

        return array_values($updates);
    }

    /**
     * Đơn mới nhất trước; lọc theo trạng thái đơn con thì chỉ giữ đơn con có trạng thái đó.
     *
     * @return array{items: list<array<string, mixed>>, pagination: array{page: int, perPage: int, total: int, lastPage: int}}
     */
    public function list(User $user, ?OrderStatus $status, int $page): array
    {
        $orders = DB::table('orders')->where('user_id', $user->id)
            ->when($status, fn ($query) => $query->whereExists(fn ($sub) => $sub->selectRaw('1')->from('suborders')
                ->whereColumn('suborders.order_id', 'orders.id')->where('suborders.status', $status?->value)));
        $total = $orders->count();
        $lastPage = max(1, (int) ceil($total / self::PER_PAGE));
        $rows = $page > $lastPage ? collect() : $orders->orderByDesc('created_at')->orderByDesc('id')
            ->forPage($page, self::PER_PAGE)->get(['id', 'order_code', 'created_at', 'total_amount', 'payment_status']);

        $suborders = $this->suborders($this->ids($rows), $status);
        $items = $this->items($this->ids($suborders));

        return [
            'items' => array_values($rows->map(fn (stdClass $order) => [
                'id' => (string) $order->id,
                'orderCode' => (string) $order->order_code,
                'createdAt' => $this->time($order->created_at),
                'total' => $this->money($order->total_amount),
                'paymentStatus' => (string) $order->payment_status,
                'suborders' => array_values($suborders->where('order_id', $order->id)->map(fn (stdClass $suborder) => [
                    ...$this->suborderSummary($suborder),
                    'items' => array_values($items->get($suborder->id, collect())->take(3)->all()),
                    'itemCount' => (int) $items->get($suborder->id, collect())->sum('quantity'),
                ])->all()),
            ])->all()),
            'pagination' => ['page' => $page, 'perPage' => self::PER_PAGE, 'total' => $total, 'lastPage' => $lastPage],
        ];
    }

    /** @return array<string, mixed> */
    public function detail(User $user, string $orderId): array
    {
        $order = $this->ownedOrder($user, $orderId);
        $suborders = $this->suborders([$order->id]);
        $items = $this->items($this->ids($suborders));
        $history = $this->history($user, $suborders);
        $address = DB::table('orderaddresses')->where('id', $suborders->first()?->order_address_id)
            ->first(['recipient_name', 'recipient_phone', 'recipient_city', 'ward', 'address_detail']);
        $vouchers = DB::table('ordercouponallocations as a')->join('coupons as c', 'c.id', '=', 'a.coupon_id')
            ->where('a.order_id', $order->id)->pluck('c.code', 'a.suborder_id');
        // Đánh giá đã gửi cho từng dòng hàng (SCRUM-98), theo đơn con + biến thể.
        $reviews = DB::table('productreviews')->where('user_id', $user->id)->whereIn('suborder_id', $this->ids($suborders))
            ->get(['id', 'suborder_id', 'variant_id', 'rating'])->keyBy(fn (stdClass $review) => $review->suborder_id.'|'.$review->variant_id);

        return [
            'id' => (string) $order->id,
            'orderCode' => (string) $order->order_code,
            'createdAt' => $this->time($order->created_at),
            'paymentMethod' => (string) $order->payment_method,
            'paymentStatus' => (string) $order->payment_status,
            'subtotal' => $this->money($order->subtotal),
            'discountAmount' => $this->money($order->discount_amount),
            'total' => $this->money($order->total_amount),
            'address' => $address === null ? null : [
                'recipientName' => $address->recipient_name,
                'recipientPhone' => $address->recipient_phone,
                'line' => implode(', ', array_filter([$address->address_detail, $address->ward, $address->recipient_city])),
            ],
            'suborders' => array_values($suborders->map(fn (stdClass $suborder) => [
                ...$this->suborderSummary($suborder),
                'subtotal' => $this->money($suborder->subtotal),
                'discountAmount' => $this->money($suborder->discount_amount),
                'voucherCode' => $vouchers->get($suborder->id),
                'items' => array_values($items->get($suborder->id, collect())->map(fn (array $item) => [
                    ...$item,
                    ...$this->reviewState($suborder, $item['variantId'] ?? null, $reviews),
                ])->all()),
                'history' => array_values($history->get($suborder->id, collect())->all()),
            ])->all()),
        ];
    }

    /**
     * Khách tự hủy một đơn con còn chờ xác nhận: trả hàng giữ, hoàn lượt voucher shop, ghi lịch sử, kiểm toán và báo shop.
     *
     * @return array<string, mixed> chi tiết đơn sau khi hủy
     */
    public function cancel(User $user, string $suborderId, string $reason): array
    {
        $orderId = DB::transaction(function () use ($user, $suborderId, $reason): string {
            Checkout::lockBuyer($user->id);
            $this->lockOwner($user);
            $suborder = $this->ownedSuborder($user, $suborderId);
            $status = OrderStatus::from((string) $suborder->status);

            if ($status === OrderStatus::Cancelled) {
                throw ValidationException::withMessages(['status' => 'Đơn này đã được hủy trước đó.']);
            }
            if (! $status->customerCanCancel()) {
                throw ValidationException::withMessages(['status' => "Không thể hủy đơn đang ở trạng thái \"{$status->label()}\". Vui lòng liên hệ cửa hàng."]);
            }
            if ($suborder->payment_status !== 'PENDING') {
                throw ValidationException::withMessages(['status' => 'Trạng thái thanh toán hiện tại không cho phép tự hủy đơn.']);
            }

            foreach (DB::table('orderdetails')->where('suborder_id', $suborder->id)->whereNotNull('variant_id')
                ->orderBy('variant_id')->get(['variant_id', 'quantity']) as $line) {
                $this->stock->releaseReservation((string) $line->variant_id, (int) $line->quantity, $user, 'Khách hủy đơn '.$suborder->order_code.'.');
            }

            // Voucher shop thuộc riêng đơn con này: hoàn lượt dùng để khách dùng lại được.
            $couponId = DB::table('couponredemtions')->where('suborder_id', $suborder->id)->value('coupon_id');
            if ($couponId !== null) {
                DB::table('coupons')->where('id', $couponId)->where('used_count', '>', 0)->decrement('used_count');
                DB::table('couponredemtions')->where('suborder_id', $suborder->id)->update(['released_at' => now()]);
            }

            DB::table('suborders')->where('id', $suborder->id)->update(['status' => OrderStatus::Cancelled->value, 'updated_at' => now()]);
            OrderHistory::record($suborder->id, OrderStatus::Pending, OrderStatus::Cancelled, $user, 'Khách hủy đơn: '.$reason);
            $this->audit->record($user, $suborder, $couponId === null ? null : (string) $couponId, $reason);
            $this->recalculateOrder((string) $suborder->order_id);
            $this->settlePayment((string) $suborder->order_id);
            $this->notifications->send((int) $suborder->owner_user_id, 'SUBORDER', (string) $suborder->id,
                'Khách đã hủy đơn '.$suborder->order_code, "Lý do: $reason");
            event(new SuborderTransitioned($suborder->id, 'PENDING', 'CANCELLED'));

            return (string) $suborder->order_id;
        }, 5);

        return $this->detail($user, $orderId);
    }

    /**
     * Khách xác nhận đã nhận một đơn con đang giao: chuyển sang đã giao, trừ hẳn tồn kho,
     * và khi mọi đơn con chưa hủy đều đã giao thì đơn COD được tính là đã thanh toán.
     *
     * @return array<string, mixed> chi tiết đơn sau khi xác nhận
     */
    public function confirmReceived(User $user, string $suborderId): array
    {
        $orderId = DB::transaction(function () use ($user, $suborderId): string {
            Checkout::lockBuyer($user->id);
            $this->lockOwner($user);
            $suborder = $this->ownedSuborder($user, $suborderId);
            $status = OrderStatus::from((string) $suborder->status);

            if ($status === OrderStatus::Delivered) {
                throw ValidationException::withMessages(['status' => 'Bạn đã xác nhận nhận đơn này trước đó.']);
            }
            if (! $status->customerCanConfirmReceived()) {
                throw ValidationException::withMessages(['status' => "Chỉ xác nhận được khi đơn đang giao (hiện tại: {$status->label()})."]);
            }

            foreach (DB::table('orderdetails')->where('suborder_id', $suborder->id)->whereNotNull('variant_id')
                ->orderBy('variant_id')->get(['variant_id', 'quantity']) as $line) {
                $this->stock->fulfillReservation((string) $line->variant_id, (int) $line->quantity, $user, 'Giao thành công đơn '.$suborder->order_code.'.');
            }

            DB::table('suborders')->where('id', $suborder->id)->update(['status' => OrderStatus::Delivered->value, 'updated_at' => now()]);
            OrderHistory::record($suborder->id, OrderStatus::Shipping, OrderStatus::Delivered, $user, 'Khách xác nhận đã nhận hàng.');

            $this->settlePayment((string) $suborder->order_id);
            $this->notifications->send((int) $suborder->owner_user_id, 'SUBORDER', (string) $suborder->id,
                'Khách đã nhận đơn '.$suborder->order_code, 'Đơn hàng đã được giao thành công.');
            event(new SuborderTransitioned($suborder->id, 'SHIPPING', 'COMPLETED'));

            return (string) $suborder->order_id;
        }, 5);

        return $this->detail($user, $orderId);
    }

    private function lockOwner(User $user): void
    {
        User::query()->whereKey($user->getKey())->lockForUpdate()->first();
    }

    private function ownedOrder(User $user, string $orderId): stdClass
    {
        $order = ! Str::isUuid($orderId) ? null : DB::table('orders as o')->leftJoin('payments as p', 'p.id', '=', 'o.payment_id')
            ->where('o.id', $orderId)->where('o.user_id', $user->id)
            ->first(['o.id', 'o.order_code', 'o.created_at', 'o.subtotal', 'o.discount_amount', 'o.total_amount', 'o.payment_status', 'p.payment_method']);
        abort_if($order === null, 404, 'Không tìm thấy đơn hàng.');

        return $order;
    }

    /** Đơn con của khách, khóa để hai thao tác cùng lúc chạy lần lượt. */
    private function ownedSuborder(User $user, string $suborderId): stdClass
    {
        $suborder = ! Str::isUuid($suborderId) ? null : DB::table('suborders as s')
            ->join('orders as o', 'o.id', '=', 's.order_id')
            ->join('shops as sh', 'sh.id', '=', 's.shop_id')
            ->where('s.id', $suborderId)->where('o.user_id', $user->id)->lockForUpdate()
            ->first(['s.id', 's.status', 's.order_id', 's.order_code', 'o.created_at as ordered_at', 'o.payment_status', 'sh.owner_user_id']);
        abort_if($suborder === null, 404, 'Không tìm thấy đơn hàng.');

        return $suborder;
    }

    /** Tổng đơn = tổng các đơn con chưa hủy. */
    private function recalculateOrder(string $orderId): void
    {
        $active = DB::table('suborders')->where('order_id', $orderId)->whereNotIn('status', [OrderStatus::Cancelled->value, OrderStatus::Returned->value]);
        $sum = fn (string $column) => $this->money((clone $active)->sum($column));
        DB::table('orders')->where('id', $orderId)->update([
            'subtotal' => $sum('subtotal'), 'discount_amount' => $sum('discount_amount'), 'total_amount' => $sum('total_amount'), 'updated_at' => now(),
        ]);
    }

    /**
     * Trạng thái thanh toán COD theo các đơn con, dùng chung cho hủy đơn và xác nhận đã nhận hàng
     * (thứ tự hai thao tác không làm đổi kết quả):
     * - còn đơn con chưa giao, chưa hủy: vẫn chờ thanh toán;
     * - mọi đơn con đã hủy: hủy thanh toán;
     * - còn lại (mọi đơn con chưa hủy đều đã giao): đã thu tiền khi giao, tính là đã thanh toán.
     * Chỉ đổi khi đơn đang chờ thanh toán.
     */
    private function settlePayment(string $orderId): void
    {
        $statuses = DB::table('suborders')->where('order_id', $orderId)->pluck('status')->map(fn ($status) => (string) $status);
        $finished = [OrderStatus::Delivered->value, OrderStatus::Cancelled->value, OrderStatus::Returned->value];
        if ($statuses->contains(fn (string $status) => ! in_array($status, $finished, true))) {
            return;
        }

        DB::table('orders')->where('id', $orderId)->where('payment_status', 'PENDING')->update([
            'payment_status' => $statuses->contains(OrderStatus::Delivered->value) ? 'PAID' : 'CANCELLED',
            'updated_at' => now(),
        ]);
    }

    /**
     * @param  list<string>  $orderIds
     * @return Collection<int, stdClass>
     */
    private function suborders(array $orderIds, ?OrderStatus $status = null): Collection
    {
        return DB::table('suborders as s')->join('shops as sh', 'sh.id', '=', 's.shop_id')
            ->whereIn('s.order_id', $orderIds)->when($status, fn ($query) => $query->where('s.status', $status?->value))
            ->orderBy('sh.shop_name')->orderBy('s.id')
            ->get(['s.id', 's.order_id', 's.order_code', 's.status', 's.subtotal', 's.discount_amount', 's.total_amount', 's.order_address_id',
                'sh.id as shop_id', 'sh.shop_name', 'sh.slug as shop_slug']);
    }

    /** @return array<string, mixed> */
    private function suborderSummary(stdClass $suborder): array
    {
        $status = OrderStatus::from((string) $suborder->status);

        return [
            'id' => (string) $suborder->id,
            'orderCode' => (string) $suborder->order_code,
            'shop' => ['id' => (string) $suborder->shop_id, 'name' => (string) $suborder->shop_name, 'slug' => (string) $suborder->shop_slug],
            'status' => $status->value,
            'statusLabel' => $status->label(),
            'total' => $this->money($suborder->total_amount),
            'canCancel' => $status->customerCanCancel(),
            'canConfirmReceived' => $status->customerCanConfirmReceived(),
        ];
    }

    /**
     * Khách đánh giá được dòng hàng của đơn con đã giao, khi biến thể còn tồn tại và chưa đánh giá (SCRUM-98).
     *
     * @param  Collection<array-key, stdClass>  $reviews
     * @return array{canReview: bool, review: array{id: string, rating: int}|null}
     */
    private function reviewState(stdClass $suborder, mixed $variantId, Collection $reviews): array
    {
        $review = is_string($variantId) ? $reviews->get($suborder->id.'|'.$variantId) : null;

        return [
            'canReview' => $review === null && is_string($variantId) && $suborder->status === OrderStatus::Delivered->value,
            'review' => $review === null ? null : ['id' => (string) $review->id, 'rating' => (int) $review->rating],
        ];
    }

    /**
     * Dòng hàng theo đơn con; ảnh và đường dẫn lấy từ sản phẩm hiện tại nếu còn.
     *
     * @param  list<string>  $suborderIds
     * @return Collection<array-key, Collection<int, OrderItem>>
     */
    private function items(array $suborderIds): Collection
    {
        return DB::table('orderdetails as d')
            ->leftJoin('product_variants as v', 'v.id', '=', 'd.variant_id')
            ->leftJoin('products as p', 'p.id', '=', 'v.product_id')
            ->whereIn('d.suborder_id', $suborderIds)->orderBy('d.product_name')->orderBy('d.id')
            ->get(['d.suborder_id', 'd.variant_id', 'd.product_name', 'd.price', 'd.quantity', 'd.discount_amount', 'd.total_amount', 'v.sku', 'v.product_id', 'p.slug', 'p.thumbnail_url'])
            ->groupBy('suborder_id')
            ->map(fn (Collection $lines) => $lines->map(fn (stdClass $line) => [
                'productName' => (string) $line->product_name,
                'variantId' => is_string($line->variant_id) && $line->product_id !== null ? $line->variant_id : null,
                'productSlug' => is_string($line->slug) ? $line->slug : null,
                'thumbnailUrl' => is_string($line->thumbnail_url) ? $line->thumbnail_url : null,
                'sku' => is_string($line->sku) ? $line->sku : null,
                'price' => $this->money($line->price),
                'quantity' => (int) $line->quantity,
                'lineTotal' => $this->money((float) $line->price * (int) $line->quantity),
            ])->values());
    }

    /**
     * Lịch sử trạng thái, cũ trước mới sau. Không lộ tên người thao tác, chỉ cho biết là ai.
     *
     * @param  Collection<int, stdClass>  $suborders
     * @return Collection<array-key, Collection<int, HistoryEntry>>
     */
    private function history(User $user, Collection $suborders): Collection
    {
        $owners = DB::table('shops')->whereIn('id', $suborders->pluck('shop_id'))->pluck('owner_user_id', 'id');
        $shopBySuborder = $suborders->pluck('shop_id', 'id');

        return OrderHistory::sort(DB::table('orderstatushistories')->whereIn('suborder_id', $suborders->pluck('id'))->get())
            ->groupBy('suborder_id')
            ->map(fn (Collection $rows, string $suborderId) => $rows->map(fn (stdClass $row) => [
                'oldStatus' => $row->old_status,
                'newStatus' => (string) $row->new_status,
                'newStatusLabel' => OrderStatus::tryFrom((string) $row->new_status)?->label() ?? (string) $row->new_status,
                'note' => $row->note,
                'actor' => match (true) {
                    $row->changed_by === null => 'Hệ thống',
                    (int) $row->changed_by === $user->id => 'Bạn',
                    (int) $row->changed_by === (int) $owners->get($shopBySuborder->get($suborderId)) => 'Cửa hàng',
                    default => 'Quản trị viên',
                },
                'createdAt' => $this->time($row->created_at),
            ])->values());
    }

    /**
     * @param  Collection<int, stdClass>  $rows
     * @return list<string>
     */
    private function ids(Collection $rows): array
    {
        return array_values($rows->map(fn (stdClass $row) => (string) $row->id)->all());
    }

    private function money(mixed $value): string
    {
        return number_format((float) $value, 2, '.', '');
    }

    private function time(mixed $value): ?string
    {
        return $value === null ? null : (string) Carbon::parse((string) $value)->toIso8601String();
    }
}
