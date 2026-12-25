<?php

namespace App\Services\FlashSales;

use App\Models\Shop;
use App\Models\User;
use App\Services\Catalog\ProductCatalog;
use App\Services\Orders\Checkout;
use App\Services\Vouchers\VoucherMoney as Money;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use stdClass;

class Campaigns
{
    public function authorize(User $actor, string $shop): void
    {
        abort_unless($actor->hasRole('ADMIN') || ($actor->hasRole('SHOP_OWNER') && DB::table('shops')->where('id', $shop)->where('owner_user_id', $actor->id)->exists()), 403);
    }

    public function state(stdClass $campaign): string
    {
        if ($campaign->approval_status !== 'APPROVED') {
            return 'DRAFT';
        }
        $now = now();

        return $campaign->ended_at !== null || CarbonImmutable::parse($campaign->end_at)->lessThanOrEqualTo($now) ? 'ENDED'
            : (CarbonImmutable::parse($campaign->start_at)->greaterThan($now) ? 'SCHEDULED' : 'LIVE');
    }

    /** @return array<string, mixed> */
    public function present(stdClass $campaign): array
    {
        return [...(array) $campaign, 'state' => $this->state($campaign),
            'startAt' => CarbonImmutable::parse($campaign->start_at)->utc()->toISOString(), 'endAt' => CarbonImmutable::parse($campaign->end_at)->utc()->toISOString(),
            'items' => DB::table('flash_offers as f')->join('product_variants as v', 'v.id', '=', 'f.variant_id')->join('products as p', 'p.id', '=', 'v.product_id')
                ->where('f.campaign_id', $campaign->id)->orderBy('v.id')->get(['f.*', 'v.sku', 'v.price as current_price', 'p.name as product_name'])->all()];
    }

    /** @param array<string, mixed> $data */
    public function save(User $actor, array $data, ?string $id = null): string
    {
        return DB::transaction(function () use ($actor, $data, $id): string {
            Checkout::lockBuyer($actor->id);
            $this->authorize($actor, $data['shopId']);
            $variants = array_column($data['items'], 'variantId');
            if ($id !== null) {
                $variants = array_merge($variants, DB::table('flash_offers')->where('campaign_id', $id)->pluck('variant_id')->all());
            }
            DB::table('product_variants')->whereIn('id', $variants)->orderBy('id')->lockForUpdate()->get();
            if ($id !== null) {
                $campaign = DB::table('flash_campaigns')->where('id', $id)->lockForUpdate()->first();
                abort_if($campaign === null, 404);
                $this->authorize($actor, $campaign->shop_id);
                abort_unless($campaign->shop_id === $data['shopId'] && in_array($campaign->approval_status, ['DRAFT', 'REJECTED'], true), 409, 'Chỉ sửa chiến dịch nháp hoặc bị từ chối; không được đổi shop.');
                abort_unless((int) $campaign->revision === (int) ($data['revision'] ?? 0), 409, 'Chiến dịch đã thay đổi, vui lòng tải lại.');
            }
            $this->validateItems($data['shopId'], $data['items']);
            $start = CarbonImmutable::parse($data['startAt'])->utc();
            $end = CarbonImmutable::parse($data['endAt'])->utc();
            if ($start->greaterThanOrEqualTo($end)) {
                throw ValidationException::withMessages(['endAt' => 'Thời gian kết thúc phải sau bắt đầu.']);
            }
            $values = ['name' => $data['name'], 'start_at' => $start, 'end_at' => $end, 'updated_at' => now(), 'approval_status' => 'DRAFT', 'review_note' => null];
            if ($id === null) {
                $id = (string) Str::uuid();
                DB::table('flash_campaigns')->insert($values + ['id' => $id, 'shop_id' => $data['shopId'], 'revision' => 1, 'state' => 'DRAFT', 'created_at' => now()]);
            } else {
                DB::table('flash_campaigns')->where('id', $id)->update($values + ['revision' => DB::raw('revision + 1')]);
                DB::table('flash_offers')->where('campaign_id', $id)->delete();
            }
            foreach ($data['items'] as $item) {
                DB::table('flash_offers')->insert(['id' => (string) Str::uuid(), 'campaign_id' => $id, 'variant_id' => $item['variantId'],
                    'sale_price' => Money::decimal(Money::cents((string) $item['salePrice'])), 'quota' => $item['quota'], 'per_customer_limit' => $item['perCustomerLimit'], 'allocated_quantity' => 0]);
            }

            return $id;
        }, 5);
    }

    /** @param list<array<string, mixed>> $items */
    private function validateItems(string $shop, array $items): void
    {
        $open = Shop::query()->openForSales()->whereKey($shop)->exists();
        $catalog = app(ProductCatalog::class);
        foreach ($items as $item) {
            $variant = DB::table('product_variants as v')->join('products as p', 'p.id', '=', 'v.product_id')->where('v.id', $item['variantId'])
                ->where('p.shop_id', $shop)->where('v.status', 'ACTIVE')->first(['v.price', 'p.id as product_id']);
            $price = Money::cents((string) $item['salePrice']);
            if (! $open || $variant === null || ! $catalog->visible($variant->product_id) || $price <= 0 || $price >= Money::cents((string) $variant->price)
                || $item['quota'] < 1 || $item['perCustomerLimit'] < 1 || $item['perCustomerLimit'] > $item['quota']) {
                throw ValidationException::withMessages(['items' => 'Biến thể phải đang bán, giá sale thấp hơn giá hiện tại, hạn mức khách dương và không vượt quota.']);
            }
        }
    }

    public function decide(User $actor, string $id, string $action, int $revision, ?string $note): void
    {
        DB::transaction(function () use ($actor, $id, $action, $revision, $note): void {
            Checkout::lockBuyer($actor->id);
            $variants = DB::table('flash_offers')->where('campaign_id', $id)->pluck('variant_id');
            DB::table('product_variants')->whereIn('id', $variants)->orderBy('id')->lockForUpdate()->get();
            $campaign = DB::table('flash_campaigns')->where('id', $id)->lockForUpdate()->first();
            abort_if($campaign === null, 404);
            $this->authorize($actor, $campaign->shop_id);
            abort_unless((int) $campaign->revision === $revision, 409, 'Chiến dịch đã thay đổi.');
            $current = $campaign->approval_status;
            $admin = $actor->hasRole('ADMIN');
            $values = ['updated_at' => now(), 'revision' => $revision + 1];
            if ($action === 'submit' || $action === 'approve') {
                abort_unless($action === 'submit' ? in_array($current, ['DRAFT', 'REJECTED'], true) : ($admin && $current === 'PENDING'), 409);
                $this->ready($campaign);
                $approved = $admin;
                $values += ['approval_status' => $approved ? 'APPROVED' : 'PENDING', 'state' => $approved ? 'SCHEDULED' : 'DRAFT',
                    'approved_by' => $approved ? $actor->id : null, 'approved_at' => $approved ? now() : null, 'review_note' => null];
            } elseif ($action === 'reject') {
                abort_unless($admin && $current === 'PENDING', 403);
                $values += ['approval_status' => 'REJECTED', 'review_note' => $note];
            } elseif ($action === 'withdraw') {
                abort_unless(in_array($current, ['PENDING', 'APPROVED'], true) && CarbonImmutable::parse($campaign->start_at)->greaterThan(now()), 409);
                $values += ['approval_status' => 'DRAFT', 'state' => 'DRAFT', 'approved_by' => null, 'approved_at' => null];
            } elseif ($action === 'end') {
                abort_unless($this->state($campaign) === 'LIVE', 409);
                $values += ['ended_at' => now(), 'state' => 'ENDED'];
            } else {
                abort(422);
            }
            DB::table('flash_campaigns')->where('id', $id)->update($values);
        }, 5);
    }

    private function ready(stdClass $campaign): void
    {
        if (CarbonImmutable::parse($campaign->start_at)->lessThanOrEqualTo(now()) || CarbonImmutable::parse($campaign->end_at)->lessThanOrEqualTo($campaign->start_at)) {
            throw ValidationException::withMessages(['startAt' => 'Chỉ lên lịch chiến dịch có thời gian bắt đầu trong tương lai.']);
        }
        $items = DB::table('flash_offers')->where('campaign_id', $campaign->id)->get();
        if ($items->isEmpty()) {
            throw ValidationException::withMessages(['items' => 'Chiến dịch phải có biến thể.']);
        }
        $this->validateItems($campaign->shop_id, array_values($items->map(fn ($item) => ['variantId' => $item->variant_id, 'salePrice' => $item->sale_price, 'quota' => $item->quota, 'perCustomerLimit' => $item->per_customer_limit])->all()));
        $overlap = DB::table('flash_campaigns as c')->join('flash_offers as f', 'f.campaign_id', '=', 'c.id')->whereIn('f.variant_id', $items->pluck('variant_id'))
            ->where('c.id', '<>', $campaign->id)->where('c.approval_status', 'APPROVED')->whereNull('c.ended_at')
            ->where('c.start_at', '<', $campaign->end_at)->where('c.end_at', '>', $campaign->start_at)->lockForUpdate()->get();
        if ($overlap->isNotEmpty()) {
            throw ValidationException::withMessages(['items' => 'Biến thể đã có Flash Sale được duyệt trùng thời gian.']);
        }
    }

    public function sync(): int
    {
        $count = 0;
        DB::table('flash_campaigns')->where('approval_status', 'APPROVED')->orderBy('id')->each(function ($campaign) use (&$count): void {
            $state = $this->state($campaign);
            // Conditional write avoids overwriting a simultaneous withdrawal/edit.
            $count += DB::table('flash_campaigns')->where('id', $campaign->id)->where('revision', $campaign->revision)->where('approval_status', 'APPROVED')
                ->where('state', '<>', $state)->update(['state' => $state]);
        });

        return $count;
    }
}
