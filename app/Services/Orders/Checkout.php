<?php

namespace App\Services\Orders;

use App\Models\User;
use App\Services\Catalog\ProductCatalog;
use App\Services\Inventory\Stock;
use App\Services\Points\KalaPoints;
use App\Services\Vouchers\VoucherMoney as Money;
use App\Services\Vouchers\VoucherRedemption;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class Checkout
{
    public function __construct(private ProductCatalog $catalog, private Stock $stock, private VoucherRedemption $vouchers, private OrderPricing $pricing) {}

    public static function lockBuyer(int $buyer): void
    {
        // An actual first write serializes SQLite too; MySQL takes the user row lock.
        DB::table('users')->where('id', $buyer)->update(['updated_at' => DB::raw('updated_at')]);
    }

    /** @param array<string, mixed> $input
     * @return array<string, mixed>
     */
    public function quote(User $buyer, array $input): array
    {
        $quote = $this->calculate($buyer, $input);
        $id = (string) Str::uuid();
        $expires = now()->addMinutes(10);
        DB::table('checkout_quotes')->insert(['id' => $id, 'user_id' => $buyer->id,
            'input' => json_encode($input, JSON_THROW_ON_ERROR), 'fingerprint' => $this->fingerprint($quote), 'expires_at' => $expires]);

        return $quote + ['quoteId' => $id, 'expiresAt' => $expires->toISOString()];
    }

    /** @return array<string, mixed> */
    public function place(User $buyer, string $quoteId, string $key): array
    {
        return DB::transaction(function () use ($buyer, $quoteId, $key): array {
            self::lockBuyer($buyer->id);
            abort_unless(DB::table('users')->where('id', $buyer->id)->where('status', 'ACTIVE')->whereNotNull('email_verified_at')->exists(), 403);
            $previous = DB::table('orders')->where('user_id', $buyer->id)->where('idempotency_key', $key)->first();
            if ($previous !== null) {
                abort_unless($previous->quote_id === $quoteId, 409, 'Khóa đặt hàng đã dùng cho nội dung khác.');

                return ['orderId' => $previous->id];
            }
            abort_if(DB::table('orders')->where('quote_id', $quoteId)->exists(), 409, 'Báo giá đã được đặt.');
            $saved = DB::table('checkout_quotes')->where('id', $quoteId)->where('user_id', $buyer->id)->where('expires_at', '>', now())->first();
            abort_if($saved === null, 409, 'Báo giá đã hết hạn. Vui lòng tính lại.');
            $input = json_decode($saved->input, true, flags: JSON_THROW_ON_ERROR);
            // Lock all variants in a stable order before reading price/stock/benefits.
            $variants = DB::table('cartdetails')->whereIn('id', $input['itemIds'])->orderBy('variant_id')->pluck('variant_id');
            DB::table('product_variants')->whereIn('id', $variants)->orderBy('id')->lockForUpdate()->get();
            $quote = $this->calculate($buyer, $input, true);
            abort_unless(hash_equals($saved->fingerprint, $this->fingerprint($quote)), 409, 'Giá hoặc ưu đãi đã thay đổi. Vui lòng tính lại.');
            $order = (string) Str::uuid();
            DB::table('orders')->insert(['id' => $order, 'user_id' => $buyer->id, 'idempotency_key' => $key, 'quote_id' => $quoteId,
                'address' => json_encode($quote['address'], JSON_THROW_ON_ERROR), 'payment_method' => 'COD', 'total' => $quote['total'], 'created_at' => now(), 'updated_at' => now()]);
            foreach ($quote['shops'] as $shop) {
                $suborder = (string) Str::uuid();
                DB::table('suborders')->insert(['id' => $suborder, 'order_id' => $order, 'shop_id' => $shop['shopId'], 'status' => 'PENDING',
                    'subtotal' => $shop['subtotal'], 'coupon_discount' => $shop['couponDiscount'], 'total' => $shop['total'], 'created_at' => now(), 'updated_at' => now()]);
                foreach ($shop['lines'] as $line) {
                    $lineId = (string) Str::uuid();
                    $this->stock->reserveForCheckout($line['variantId'], $line['quantity'], $buyer);
                    DB::table('order_lines')->insert(['id' => $lineId, 'suborder_id' => $suborder, 'variant_id' => $line['variantId'], 'product_id' => $line['productId'],
                        'product_name' => $line['productName'], 'sku' => $line['sku'], 'quantity' => $line['quantity'], 'unit_price' => $line['price'], 'line_total' => $line['lineTotal'], 'original_price' => $line['originalPrice']]);
                    $this->pricing->reserve($buyer, $lineId, $line);
                }
                if ($shop['couponId'] !== null) {
                    $discount = $this->vouchers->redeemForCheckout($shop['couponId'], $shop['shopId'], $buyer, $order, $suborder, $shop['subtotal']);
                    abort_unless($discount === $shop['couponDiscount'], 409, 'Voucher đã thay đổi.');
                }
                $this->applyBenefits($buyer, $suborder, $shop);
                DB::table('order_status_history')->insert(['suborder_id' => $suborder, 'actor_id' => $buyer->id, 'from_status' => null, 'to_status' => 'PENDING', 'created_at' => now()]);
            }
            DB::table('cartdetails')->whereIn('id', $input['itemIds'])->delete();

            return ['orderId' => $order];
        }, 5);
    }

    /** @param array<string, mixed> $input
     * @return array<string, mixed>
     */
    private function calculate(User $buyer, array $input, bool $lock = false): array
    {
        $address = DB::table('useraddresses')->where('id', $input['addressId'])->where('user_id', $buyer->id)
            ->first(['recipient_name', 'recipient_phone', 'province_city', 'ward', 'address_detail']);
        abort_if($address === null, 404, 'Không tìm thấy địa chỉ.');
        foreach ((array) $address as $value) {
            if (! is_string($value) || trim($value) === '') {
                throw ValidationException::withMessages(['addressId' => 'Vui lòng hoàn thiện địa chỉ giao hàng.']);
            }
        }
        $items = DB::table('cartdetails as d')->join('subcarts as s', 's.id', '=', 'd.subcart_id')->join('carts as c', 'c.id', '=', 's.cart_id')
            ->join('product_variants as v', 'v.id', '=', 'd.variant_id')->join('products as p', 'p.id', '=', 'v.product_id')
            ->join('shops as sh', 'sh.id', '=', 'p.shop_id')->join('inventories as i', 'i.variant_id', '=', 'v.id')
            ->where('c.user_id', $buyer->id)->whereIn('d.id', $input['itemIds'])->orderBy('p.shop_id')->orderBy('v.id')
            ->when($lock, fn ($query) => $query->lockForUpdate())
            ->get(['d.id', 'd.quantity', 'v.id as variant_id', 'v.price', 'v.sku', 'v.status', 'p.id as product_id', 'p.name', 'p.shop_id', 'sh.owner_user_id', 'i.quantity as stock', 'i.reserved_quantity']);
        if ($items->count() !== count($input['itemIds']) || $items->isEmpty()) {
            throw ValidationException::withMessages(['itemIds' => 'Giỏ hàng đã thay đổi hoặc không thuộc tài khoản.']);
        }
        $shops = [];
        $gross = 0;
        foreach ($items as $item) {
            if ($item->status !== 'ACTIVE' || ! $this->catalog->visible($item->product_id) || (int) $item->owner_user_id === $buyer->id
                || (int) $item->quantity < 1 || (int) $item->quantity > 999 || (int) $item->stock - (int) $item->reserved_quantity < (int) $item->quantity) {
                throw ValidationException::withMessages(['itemIds' => 'Sản phẩm không còn bán hoặc không đủ tồn.']);
            }
            $pricing = $this->pricing->line($buyer, (object) ['id' => $item->variant_id, 'price' => $item->price], (int) $item->quantity);
            $amount = Money::cents($pricing['price']) * (int) $item->quantity;
            $gross += $amount;
            if ($gross > 99_999_999_999_999) {
                throw ValidationException::withMessages(['itemIds' => 'Giá trị đơn hàng vượt giới hạn.']);
            }
            if (! isset($shops[$item->shop_id])) {
                $shops[$item->shop_id] = ['shopId' => $item->shop_id, 'lines' => [], 'cents' => 0];
            }
            $shops[$item->shop_id]['cents'] += $amount;
            $shops[$item->shop_id]['lines'][] = ['itemId' => $item->id, 'variantId' => $item->variant_id, 'productId' => $item->product_id,
                'productName' => $item->name, 'sku' => $item->sku, 'quantity' => (int) $item->quantity, 'price' => $pricing['price'],
                'offerId' => $pricing['offerId'], 'originalPrice' => Money::decimal(Money::cents((string) $item->price)), 'lineTotal' => Money::decimal($amount)];
        }
        foreach ($shops as &$shop) {
            $shop['subtotal'] = Money::decimal($shop['cents']);
            $shop['couponId'] = $input['couponIds'][$shop['shopId']] ?? null;
            $shop['couponDiscount'] = $shop['couponId'] === null ? '0.00' : $this->vouchers->quote($shop['couponId'], $shop['shopId'], $shop['subtotal']);
            $shop['total'] = Money::decimal($shop['cents'] - Money::cents($shop['couponDiscount']));
            unset($shop['cents']);
        }
        unset($shop);
        $result = $this->quoteBenefits($buyer, array_values($shops), $input);

        return ['address' => (array) $address, 'shops' => $result, 'shipping' => '0.00', 'paymentMethod' => 'COD',
            'total' => Money::decimal(array_sum(array_map(fn ($group) => Money::cents($group['total']), $result)))];
    }

    /** @param list<array<string, mixed>> $shops
     * @param  array<string, mixed>  $input
     * @return list<array<string, mixed>>
     */
    protected function quoteBenefits(User $buyer, array $shops, array $input): array
    {
        $points = (int) ($input['points'] ?? 0);
        $policy = config('kala');
        $unit = (int) $policy['redeem_vnd_per_point'] * 100;
        $caps = array_map(fn ($shop) => intdiv(intdiv(Money::cents($shop['total']) * (int) $policy['max_discount_percent'], 100), $unit), $shops);
        if ($points > max(0, app(KalaPoints::class)->balance($buyer->id)) || $points > array_sum($caps)) {
            throw ValidationException::withMessages(['points' => 'Xu vượt số dư hoặc hạn mức 20% tiền hàng sau voucher.']);
        }
        foreach ($shops as $index => &$shop) {
            $used = min($points, $caps[$index]);
            $points -= $used;
            $shop['pointsUsed'] = $used;
            $shop['pointsDiscount'] = Money::decimal($used * $unit);
            $shop['pointsPolicy'] = $policy;
            $shop['total'] = Money::decimal(Money::cents($shop['total']) - $used * $unit);
        }
        unset($shop);

        return $shops;
    }

    /** @param array<string, mixed> $shop */
    protected function applyBenefits(User $buyer, string $suborder, array $shop): void
    {
        $points = $shop['pointsUsed'];
        if (! is_int($points) || $points < 0) {
            throw new \LogicException('Checkout points must be a nonnegative integer.');
        }
        app(KalaPoints::class)->record($buyer->id, -$points, 'REDEEM', $suborder, 'Dùng Xu cho đơn '.$suborder);
        DB::table('suborders')->where('id', $suborder)->update(['points_used' => $shop['pointsUsed'], 'points_discount' => $shop['pointsDiscount'],
            'points_policy' => json_encode($shop['pointsPolicy'], JSON_THROW_ON_ERROR)]);
    }

    /** @param array<string, mixed> $quote */
    private function fingerprint(array $quote): string
    {
        return hash('sha256', json_encode($quote, JSON_THROW_ON_ERROR));
    }
}
