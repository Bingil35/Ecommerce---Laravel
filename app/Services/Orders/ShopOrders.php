<?php

namespace App\Services\Orders;

use App\Enums\OrderStatus;
use App\Models\Shop;
use App\Models\User;
use App\Services\Admin\ModerationNotifications;
use App\Services\Catalog\ProductCatalog;
use App\Services\Vouchers\VoucherMoney;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use stdClass;

class ShopOrders
{
    public function __construct(
        private readonly ModerationNotifications $notifications,
        private readonly ProductCatalog $catalog,
    ) {}

    /** @return LengthAwarePaginator<int, array<string, mixed>> */
    public function list(Shop $shop, ?OrderStatus $status, string $search): LengthAwarePaginator
    {
        return $this->owned($shop)
            ->when($status, fn (Builder $query) => $query->where('s.status', $status?->value))
            ->when($search !== '', fn (Builder $query) => $query->where(fn (Builder $codes) => $codes
                ->whereLike('s.order_code', '%'.$search.'%')->orWhereLike('o.order_code', '%'.$search.'%')))
            ->orderByDesc('s.created_at')->orderByDesc('s.id')
            ->paginate(15)
            ->appends(array_filter(['status' => $status?->value, 'search' => $search], fn ($value) => filled($value)))
            ->through($this->summary(...));
    }

    /** @return array<string, mixed> */
    public function detail(Shop $shop, string $suborder): array
    {
        $row = $this->owned($shop)->where('s.id', $suborder)
            ->leftJoin('payments as p', 'p.id', '=', 'o.payment_id')
            ->addSelect('s.subtotal', 's.discount_amount', 's.shipping_fee', 'a.recipient_phone', 'a.address_detail',
                'a.ward', 'a.recipient_city', 'p.payment_method')
            ->firstOrFail();

        $items = DB::table('orderdetails as d')->leftJoin('product_variants as v', 'v.id', '=', 'd.variant_id')
            ->leftJoin('products as product', fn ($join) => $join->on('product.id', '=', 'v.product_id')->where('product.shop_id', $shop->id))
            ->leftJoin('product_media as vm', fn ($join) => $join->on('vm.id', '=', 'v.primary_media_id')
                ->whereColumn('vm.product_id', 'product.id')->where('vm.media_type', 'image'))
            ->where('d.suborder_id', $row->id)->orderBy('d.product_name')->orderBy('d.id')
            ->select('d.id', 'd.product_name', 'v.sku', 'd.price', 'd.original_price', 'd.quantity', 'd.total_amount', 'd.variant_options',
                'v.id as variant_id', 'vm.id as variant_media_id', 'product.thumbnail_url')
            ->selectSub(DB::table('product_media')->whereColumn('product_id', 'product.id')->where('media_type', 'image')
                ->orderByDesc('is_cover')->orderBy('sort_order')->orderBy('id')->limit(1)->select('id'), 'cover_media_id')
            ->get();

        $legacyVariants = $items->whereNull('variant_options')->pluck('variant_id')->filter()->unique()->values();
        $legacyOptions = $this->catalog->variantOptions($legacyVariants);
        $productDiscounts = $items->map(fn (stdClass $item): int => $item->original_price === null ? 0
            : (VoucherMoney::cents($this->money($item->original_price)) - VoucherMoney::cents($this->money($item->price))) * (int) $item->quantity);
        $productDiscount = $productDiscounts->sum();

        $history = OrderHistory::sort(DB::table('orderstatushistories as h')
            ->leftJoin('users as u', 'u.id', '=', 'h.changed_by')->where('h.suborder_id', $row->id)
            ->get(['h.id', 'h.old_status', 'h.new_status', 'h.note', 'h.created_at', 'u.name as actor']))
            ->map(fn (stdClass $entry) => [
                'id' => $entry->id,
                'oldStatus' => OrderStatus::tryFrom((string) $entry->old_status)?->label() ?? $entry->old_status,
                'newStatusLabel' => OrderStatus::tryFrom((string) $entry->new_status)?->label() ?? $entry->new_status,
                'actor' => $entry->actor ?? 'Hệ thống',
                'note' => $entry->note,
                'createdAt' => $this->time($entry->created_at),
            ])->values();

        $next = OrderStatus::tryFrom((string) $row->status)?->nextForShop();

        return [
            ...$this->summary($row),
            'nextStatus' => $next?->value,
            'paymentMethod' => $row->payment_method,
            'subtotal' => $this->money($row->subtotal),
            'originalSubtotal' => $productDiscount > 0
                ? VoucherMoney::decimal(VoucherMoney::cents($this->money($row->subtotal)) + $productDiscount)
                : $this->money($row->subtotal),
            'productDiscount' => VoucherMoney::decimal($productDiscount),
            'discount' => $this->money($row->discount_amount),
            'shippingFee' => $this->money($row->shipping_fee),
            'phone' => $row->recipient_phone,
            'address' => implode(', ', array_filter([$row->address_detail, $row->ward, $row->recipient_city])),
            'items' => $items->map(fn (stdClass $item, int $index) => [
                'id' => $item->id, 'name' => $item->product_name, 'sku' => $item->sku,
                'originalPrice' => $item->original_price === null ? null : $this->money($item->original_price),
                'productDiscount' => VoucherMoney::decimal($productDiscounts->get($index, 0)),
                'options' => $item->variant_options === null
                    ? $legacyOptions->get($item->variant_id, [])
                    : json_decode($item->variant_options, true, flags: JSON_THROW_ON_ERROR),
                'optionsRecordedAtCheckout' => $item->variant_options !== null,
                'variantImageUrl' => $item->variant_media_id === null ? null : route('product-media', $item->variant_media_id, false),
                'productImageUrl' => filled($item->thumbnail_url) ? $item->thumbnail_url
                    : ($item->cover_media_id === null ? null : route('product-media', $item->cover_media_id, false)),
                'quantity' => (int) $item->quantity, 'price' => $this->money($item->price),
                'subtotal' => VoucherMoney::decimal(VoucherMoney::cents($this->money($item->price)) * (int) $item->quantity),
                'total' => $this->money($item->total_amount),
            ])->all(),
            'history' => $history->all(),
        ];
    }

    /** @return array<string, mixed> */
    public function changeStatus(Shop $shop, User $actor, string $suborder, OrderStatus $next): array
    {
        return DB::transaction(function () use ($shop, $actor, $suborder, $next): array {
            // Lock the suborder and parent order, as in the customer cancellation/receipt flow.
            $row = $this->owned($shop)->where('s.id', $suborder)->addSelect('o.user_id')->lockForUpdate()->firstOrFail();
            $current = OrderStatus::tryFrom((string) $row->status);
            if ($current === null || $current->nextForShop() !== $next) {
                throw ValidationException::withMessages([
                    'status' => 'Không thể chuyển sang trạng thái này. Hãy tải lại đơn để xem trạng thái hiện tại.',
                ]);
            }

            DB::table('suborders')->where('id', $row->id)->where('shop_id', $shop->id)->update([
                'status' => $next->value,
                'updated_at' => now(),
            ]);

            $message = $next === OrderStatus::Confirmed
                ? 'Cửa hàng đã xác nhận đơn hàng.'
                : 'Cửa hàng đã bàn giao đơn hàng để vận chuyển.';
            OrderHistory::record($row->id, $current, $next, $actor, $message);
            if ($row->user_id !== null) {
                $this->notifications->send((int) $row->user_id, 'SUBORDER', $row->id,
                    $row->order_code.' · '.$next->label(), $shop->shop_name.': '.$message);
            }

            return $this->detail($shop, $suborder);
        }, 5);
    }

    private function owned(Shop $shop): Builder
    {
        return DB::table('suborders as s')->where('s.shop_id', $shop->id)
            ->join('orders as o', 'o.id', '=', 's.order_id')
            ->join('orderaddresses as a', 'a.id', '=', 's.order_address_id')
            ->select('s.id', 's.order_id', 's.order_code', 's.status', 's.total_amount', 's.created_at', 'a.recipient_name')
            ->selectSub(DB::table('orderdetails')->whereColumn('suborder_id', 's.id')->selectRaw('COALESCE(SUM(quantity), 0)'), 'item_count');
    }

    /** @return array<string, mixed> */
    private function summary(stdClass $row): array
    {
        return [
            'id' => $row->id,
            'code' => $row->order_code,
            'status' => $row->status,
            'statusLabel' => OrderStatus::tryFrom((string) $row->status)?->label() ?? $row->status,
            'recipient' => $row->recipient_name,
            'itemCount' => (int) $row->item_count,
            'total' => $this->money($row->total_amount),
            'createdAt' => $this->time($row->created_at),
        ];
    }

    private function money(mixed $value): string
    {
        return number_format((float) $value, 2, '.', '');
    }

    private function time(?string $value): ?string
    {
        return $value === null ? null : Carbon::parse($value)->toIso8601String();
    }
}
