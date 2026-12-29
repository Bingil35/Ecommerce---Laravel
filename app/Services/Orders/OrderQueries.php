<?php

namespace App\Services\Orders;

use App\Models\User;
use App\Services\Catalog\ProductCatalog;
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
            ->join('shops as sh', 'sh.id', '=', 's.shop_id');
        if ($management) {
            abort_unless($user->hasRole('ADMIN', 'SHOP_OWNER'), 403);
            if (! $user->hasRole('ADMIN')) {
                $query->where('sh.owner_user_id', $user->id);
            }
        } else {
            $query->where('o.user_id', $user->id);
        }

        return $query->select('s.*', 'o.address', 'o.payment_method', 'sh.shop_name');
    }

    /** @return LengthAwarePaginator<int, stdClass> */
    public function listing(User $user, bool $management, ?string $status): LengthAwarePaginator
    {
        $orders = $this->query($user, $management)->when($status, fn (Builder $query) => $query->where('s.status', $status))
            ->orderByDesc('s.created_at')->orderBy('s.id')->paginate(20);
        $this->decorate($orders->getCollection());

        return $orders;
    }

    public function find(User $user, string $id): stdClass
    {
        $order = $this->query($user)->where('s.id', $id)->first();
        abort_if($order === null, 404);
        $this->decorate(collect([$order]));
        $order->history = DB::table('order_status_history')->where('suborder_id', $id)
            ->orderBy('id')->get(['to_status', 'created_at'])->map(function (stdClass $event): stdClass {
                $event->created_at = $this->date($event->created_at);

                return $event;
            });
        $order->shipping_fee = '0.00';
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
        $lines = DB::table('order_lines')->whereIn('suborder_id', $ids)->orderBy('id')->get();
        $productIds = $lines->pluck('product_id')->unique();
        $slugs = app(ProductCatalog::class)->listed()->whereIn('products.id', $productIds)->pluck('products.slug', 'products.id');
        $images = DB::table('product_media')->whereIn('product_id', $productIds)->where('media_type', 'image')->pluck('product_id')->flip();
        $lines->each(function (stdClass $line) use ($slugs, $images): void {
            $line->product_slug = $slugs->get($line->product_id);
            $line->thumbnail_url = $images->has($line->product_id)
                ? '/orders/'.$line->suborder_id.'/items/'.$line->id.'/image' : null;
            foreach (['unit_price', 'line_total', 'original_price'] as $field) {
                $line->{$field} = $line->{$field} === null ? null : (string) $line->{$field};
            }
        });
        $groupedLines = $lines->groupBy('suborder_id');
        $reviews = DB::table('customer_reviews')->whereIn('suborder_id', $ids)
            ->get(['suborder_id', 'product_id', 'status', 'rating', 'body', 'moderation_note'])->groupBy('suborder_id');
        foreach ($orders as $order) {
            $order->address = json_decode($order->address, true, flags: JSON_THROW_ON_ERROR);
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
