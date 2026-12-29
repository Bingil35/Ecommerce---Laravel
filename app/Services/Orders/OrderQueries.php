<?php

namespace App\Services\Orders;

use App\Models\User;
use App\Services\Catalog\ProductCatalog;
use App\Services\Vouchers\VoucherMoney as Money;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use stdClass;

class OrderQueries
{
    public function query(User $user, bool $management = false): Builder
    {
        $query = DB::table('suborders as s')->join('orders as o', 'o.id', '=', 's.order_id')
            ->join('shops as sh', 'sh.id', '=', 's.shop_id')
            ->join('orderaddresses as a', 'a.id', '=', 's.order_address_id')
            ->leftJoin('payments as pay', 'pay.id', '=', 'o.payment_id');
        if ($management) {
            abort_unless($user->hasRole('ADMIN', 'SHOP_OWNER'), 403);
            if (! $user->hasRole('ADMIN')) {
                $query->where('sh.owner_user_id', $user->id);
            }
        } else {
            $query->where('o.user_id', $user->id);
        }

        return $query->select('s.*', 'o.order_code', 'pay.payment_method', 'sh.shop_name', 'a.recipient_name', 'a.recipient_phone',
            'a.address_detail', 'a.ward', 'a.recipient_city')
            ->selectRaw('s.total_amount as total, (s.discount_amount - s.points_discount) as coupon_discount');
    }

    /** @return LengthAwarePaginator<int, stdClass> */
    public function listing(User $user, bool $management, ?string $status, ?int $page = null): LengthAwarePaginator
    {
        $orders = $this->query($user, $management)->when($status, fn (Builder $query) => $query->where('s.status', $status === 'COMPLETED' ? 'DELIVERED' : $status))
            ->orderByDesc('s.created_at')->orderBy('s.id')->paginate(20, ['*'], 'page', $page);
        $this->decorate($orders->getCollection());

        return $orders;
    }

    public function find(User $user, string $id): stdClass
    {
        $order = $this->query($user)->where('s.id', $id)->first();
        abort_if($order === null, 404);
        $this->decorate(collect([$order]));
        $order->history = DB::table('orderstatushistories')->where('suborder_id', $id)
            ->orderBy('created_at')->orderByRaw("CASE new_status WHEN 'PENDING' THEN 1 WHEN 'CONFIRMED' THEN 2 WHEN 'SHIPPING' THEN 3 WHEN 'DELIVERED' THEN 4 WHEN 'CANCELLED' THEN 5 ELSE 6 END")
            ->get(['new_status as to_status', 'created_at'])->map(function (stdClass $event): stdClass {
                $event->to_status = $event->to_status === 'DELIVERED' ? 'COMPLETED' : $event->to_status;
                $event->created_at = $event->created_at === null ? null : $this->date($event->created_at);

                return $event;
            });
        $order->shipping_fee = Money::decimal(Money::cents((string) $order->shipping_fee));
        $order->points_refunded = DB::table('kala_transactions')->where('source', $id)->where('kind', 'REVERSE_REDEEM')->exists();

        return $order;
    }

    /** @param Collection<int, stdClass> $orders */
    private function decorate(Collection $orders): void
    {
        if ($orders->isEmpty()) {
            return;
        }
        $ids = $orders->pluck('id');
        $lines = DB::table('orderdetails')->whereIn('suborder_id', $ids)->orderBy('id')->get(['*', 'price as unit_price']);
        $productIds = $lines->pluck('product_id')->unique();
        $slugs = app(ProductCatalog::class)->listed()->whereIn('products.id', $productIds)->pluck('products.slug', 'products.id');
        $images = DB::table('product_media')->whereIn('product_id', $productIds)->where('media_type', 'image')->pluck('product_id')->flip();
        $lines->each(function (stdClass $line) use ($slugs, $images): void {
            $line->line_total = Money::decimal(Money::cents((string) $line->price) * $line->quantity);
            $line->product_slug = $slugs->get($line->product_id);
            $line->thumbnail_url = $images->has($line->product_id)
                ? '/orders/'.$line->suborder_id.'/items/'.$line->id.'/image' : null;
            foreach (['unit_price', 'line_total', 'original_price'] as $field) {
                $line->{$field} = $line->{$field} === null ? null : (string) $line->{$field};
            }
        });
        $groupedLines = $lines->groupBy('suborder_id');
        $reviews = DB::table('productreviews')->whereIn('suborder_id', $ids)
            ->get(['suborder_id', 'product_id', 'status', 'rating', 'content as body', 'moderation_note'])->groupBy('suborder_id');
        foreach ($orders as $order) {
            $order->status = $order->status === 'DELIVERED' ? 'COMPLETED' : $order->status;
            $order->address = ['recipient_name' => $order->recipient_name, 'recipient_phone' => $order->recipient_phone,
                'address_detail' => $order->address_detail, 'ward' => $order->ward, 'province_city' => $order->recipient_city];
            $order->lines = $groupedLines->get($order->id, collect())->values();
            $order->reviews = $reviews->get($order->id, collect())->values();
            $order->created_at = $this->date($order->created_at);
            $order->updated_at = $this->date($order->updated_at);
            foreach (['subtotal', 'coupon_discount', 'points_discount', 'total'] as $field) {
                $order->{$field} = (string) $order->{$field};
            }
            // Internal reward policy is not part of the customer presentation.
            unset($order->points_policy);
        }
    }

    private function date(string $value): string
    {
        return CarbonImmutable::parse($value, config('app.timezone', 'UTC'))->utc()->toISOString();
    }
}
