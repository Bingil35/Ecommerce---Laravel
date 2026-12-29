<?php

namespace App\Services\FlashSales;

use App\Events\SuborderTransitioned;
use App\Models\User;
use App\Services\Catalog\ProductCatalog;
use App\Services\Vouchers\VoucherMoney as Money;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use stdClass;

class FlashSales
{
    private function offers(): Builder
    {
        return DB::table('flash_offers as f')->join('flash_campaigns as c', 'c.id', '=', 'f.campaign_id')
            ->join('product_variants as v', 'v.id', '=', 'f.variant_id')->join('products as p', 'p.id', '=', 'v.product_id')
            ->join('inventories as i', 'i.variant_id', '=', 'v.id')->join('shops as s', 's.id', '=', 'p.shop_id')
            ->where('c.approval_status', 'APPROVED')->whereNull('c.ended_at')->where('c.end_at', '>', now())
            ->where('v.status', 'ACTIVE')->where('f.sale_price', '>', 0)->whereColumn('f.sale_price', '<', 'v.price')
            ->whereIn('p.id', app(ProductCatalog::class)->listed()->select('products.id'));
    }

    private function candidate(string $variant, bool $lock = false): ?stdClass
    {
        return $this->offers()->where('v.id', $variant)->where('c.start_at', '<=', now())->orderBy('c.start_at')->orderBy('f.id')
            ->when($lock, fn (Builder $query) => $query->lockForUpdate())
            ->first(['f.*', 'c.name', 'c.start_at', 'c.end_at', 'v.price as original_price', 'p.name as product_name', 'p.slug', 'p.thumbnail_url', 'v.sku',
                'i.quantity as stock', 'i.reserved_quantity', 's.shop_name']);
    }

    /** @return array<string, mixed>|null */
    public function preview(string $variant): ?array
    {
        return $this->previews([$variant])[$variant] ?? null;
    }

    /** @param array<int, string> $variants
     * @return array<string, array<string, mixed>>
     */
    public function previews(array $variants): array
    {
        if ($variants === []) {
            return [];
        }
        $rows = $this->offers()->whereIn('v.id', $variants)->where('c.start_at', '<=', now())->orderBy('c.start_at')->orderBy('f.id')
            ->get(['f.*', 'c.name', 'c.start_at', 'c.end_at', 'v.price as original_price', 'p.name as product_name', 'p.slug', 'p.thumbnail_url', 'v.sku',
                'i.quantity as stock', 'i.reserved_quantity', 's.shop_name']);
        $result = [];
        foreach ($rows as $offer) {
            $result[$offer->variant_id] ??= $this->present($offer);
        }

        return $result;
    }

    /** @return array{price: string, offerId: string|null} */
    public function price(User $buyer, stdClass $variant, int $quantity): array
    {
        $offer = $this->candidate($variant->id);
        if ($offer === null) {
            return ['price' => Money::decimal(Money::cents((string) $variant->price)), 'offerId' => null];
        }
        $this->assertAllowance($offer, $buyer, $quantity);

        return ['price' => Money::decimal(Money::cents((string) $offer->sale_price)), 'offerId' => $offer->id];
    }

    private function assertAllowance(stdClass $offer, User $buyer, int $quantity, bool $lock = false): void
    {
        $rows = DB::table('flash_reservations')->where('offer_id', $offer->id)->where('user_id', $buyer->id)->whereNull('released_at')
            ->when($lock, fn (Builder $query) => $query->lockForUpdate())->get(['quantity']);
        // Lock concrete reservation rows; an aggregate FOR UPDATE is not sufficient on InnoDB.
        $previous = 0;
        foreach ($rows as $row) {
            $previous += (int) $row->quantity;
        }
        abort_if($quantity < 1 || $quantity + (int) $previous > (int) $offer->per_customer_limit, 409, 'Vượt giới hạn Flash Sale của khách hàng.');
        abort_if($quantity > (int) $offer->quota - (int) $offer->allocated_quantity, 409, 'Không còn đủ quota Flash Sale.');
    }

    /** @param array<string, mixed> $line */
    public function reserve(User $buyer, string $lineId, array $line): void
    {
        if ($line['offerId'] === null) {
            return;
        }
        $offer = $this->candidate($line['variantId'], true);
        abort_if($offer === null || $offer->id !== $line['offerId'] || Money::cents((string) $offer->sale_price) !== Money::cents($line['price']), 409, 'Flash Sale đã thay đổi hoặc kết thúc.');
        $quantity = $line['quantity'];
        if (! is_int($quantity)) {
            throw new \LogicException('Order quantity must be an integer.');
        }
        $this->assertAllowance($offer, $buyer, $quantity, true);
        $updated = DB::table('flash_offers')->where('id', $offer->id)->whereRaw('allocated_quantity <= quota - ?', [$quantity])->increment('allocated_quantity', $quantity);
        abort_unless($updated === 1, 409, 'Không còn đủ quota Flash Sale.');
        DB::table('flash_reservations')->insert(['id' => (string) Str::uuid(), 'order_line_id' => $lineId, 'offer_id' => $offer->id,
            'user_id' => $buyer->id, 'quantity' => $quantity, 'created_at' => now()]);
    }

    public function order(SuborderTransitioned $event): void
    {
        if ($event->to !== 'CANCELLED') {
            return;
        }
        $reservations = DB::table('flash_reservations as r')->join('orderdetails as l', 'l.id', '=', 'r.order_line_id')
            ->where('l.suborder_id', $event->suborderId)->whereNull('r.released_at')->orderBy('r.offer_id')->lockForUpdate()->get(['r.*']);
        foreach ($reservations as $reservation) {
            $released = DB::table('flash_reservations')->where('id', $reservation->id)->whereNull('released_at')->update(['released_at' => now()]);
            if ($released === 1) {
                $changed = DB::table('flash_offers')->where('id', $reservation->offer_id)->where('allocated_quantity', '>=', $reservation->quantity)->decrement('allocated_quantity', (int) $reservation->quantity);
                abort_unless($changed === 1, 409, 'Quota Flash Sale không khớp.');
            }
        }
    }

    /** @return LengthAwarePaginator<int, array<string, mixed>> */
    public function listing(string $when, ?string $product = null): LengthAwarePaginator
    {
        $offers = $this->offers();
        if ($product !== null) {
            $offers->where('p.id', $product);
        }
        if ($when === 'upcoming') {
            $offers->where('c.start_at', '>', now());
        } elseif ($when === 'live') {
            $offers->where('c.start_at', '<=', now());
        }
        $campaigns = DB::table('flash_campaigns')->whereIn('id', (clone $offers)->select('c.id'))
            ->orderBy('start_at')->orderBy('id')->paginate(10);
        $campaigns->getCollection()->transform(function (stdClass $campaign) use ($offers): array {
            $items = (clone $offers)->where('c.id', $campaign->id)->orderBy('f.id')->get(['f.*', 'c.name', 'c.start_at', 'c.end_at', 'v.price as original_price',
                'p.name as product_name', 'p.slug', 'p.thumbnail_url', 'v.sku', 'i.quantity as stock', 'i.reserved_quantity', 's.shop_name']);

            return ['id' => $campaign->id, 'name' => $campaign->name, 'state' => app(Campaigns::class)->state($campaign),
                'startAt' => CarbonImmutable::parse($campaign->start_at)->utc()->toISOString(), 'endAt' => CarbonImmutable::parse($campaign->end_at)->utc()->toISOString(),
                'items' => $items->map(fn ($offer) => $this->present($offer))->all()];
        });

        return $campaigns;
    }

    /** @return array<string, mixed> */
    private function present(stdClass $offer): array
    {
        $remaining = max(0, (int) $offer->quota - (int) $offer->allocated_quantity);

        return ['offerId' => $offer->id, 'campaignId' => $offer->campaign_id, 'variantId' => $offer->variant_id, 'name' => $offer->name,
            'serverNow' => now()->toISOString(),
            'productName' => $offer->product_name, 'productSlug' => $offer->slug, 'thumbnailUrl' => $offer->thumbnail_url, 'sku' => $offer->sku, 'shopName' => $offer->shop_name,
            'startAt' => CarbonImmutable::parse($offer->start_at)->utc()->toISOString(), 'endAt' => CarbonImmutable::parse($offer->end_at)->utc()->toISOString(),
            'originalPrice' => Money::decimal(Money::cents((string) $offer->original_price)), 'salePrice' => Money::decimal(Money::cents((string) $offer->sale_price)),
            'quota' => (int) $offer->quota, 'remainingQuota' => $remaining, 'perCustomerLimit' => (int) $offer->per_customer_limit,
            'purchasableQuantity' => min($remaining, max(0, (int) $offer->stock - (int) $offer->reserved_quantity), (int) $offer->per_customer_limit)];
    }
}
