<?php

namespace App\Services\Orders;

use App\Services\Checkout\Checkout;
use App\Services\Reviews\ProductReviews;
use App\Services\Vouchers\VoucherMoney as Money;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/** Upgrade the pre-main feature schema without changing order, line or ledger source IDs. */
class LegacyCommerceUpgrade
{
    public static function archive(): void
    {
        if (! Schema::hasTable('orders') || Schema::hasColumn('orders', 'order_code')) {
            return;
        }
        if (! Schema::hasColumn('orders', 'quote_id')) {
            throw new \RuntimeException('Unrecognized order schema; refusing to replace existing orders.');
        }
        foreach (['orders', 'suborders', 'order_lines', 'order_status_history', 'customer_reviews'] as $table) {
            if (Schema::hasTable($table)) {
                Schema::rename($table, 'legacy_'.$table);
            }
        }
    }

    public static function extensions(bool $includePoints = false): void
    {
        if (! Schema::hasTable('checkout_quotes')) {
            Schema::create('checkout_quotes', function (Blueprint $table): void {
                $table->uuid('id')->primary();
                $table->foreignId('user_id')->constrained()->cascadeOnDelete();
                $table->json('input');
                $table->char('fingerprint', 64);
                $table->dateTime('expires_at');
            });
        }
        if (! Schema::hasColumn('orders', 'quote_id')) {
            Schema::table('orders', function (Blueprint $table): void {
                $table->string('idempotency_key', 100)->nullable();
                $table->uuid('quote_id')->nullable();
                $table->unique(['user_id', 'idempotency_key'], 'orders_checkout_request_unique');
                $table->unique('quote_id', 'orders_checkout_quote_unique');
            });
        }
        if (! Schema::hasColumn('orderdetails', 'product_id')) {
            Schema::table('orderdetails', function (Blueprint $table): void {
                $table->foreignUuid('product_id')->nullable()->constrained('products')->nullOnDelete();
                $table->string('sku')->nullable();
            });
        }
        if (! Schema::hasColumn('productreviews', 'status')) {
            Schema::table('productreviews', function (Blueprint $table): void {
                // Existing main reviews were already public before moderation was introduced.
                $table->string('status', 30)->default('APPROVED');
                $table->text('moderation_note')->nullable();
            });
        }
        if ($includePoints && ! Schema::hasColumn('suborders', 'points_used')) {
            Schema::table('suborders', function (Blueprint $table): void {
                $table->unsignedBigInteger('points_used')->default(0);
                $table->decimal('points_discount', 18, 2)->default(0);
                $table->json('points_policy')->nullable();
            });
        }
        if (! Schema::hasColumn('couponredemtions', 'released_at')) {
            Schema::table('couponredemtions', fn (Blueprint $table) => $table->dateTime('released_at')->nullable());
        }
    }

    public static function transfer(): void
    {
        self::extensions(true);
        if (! Schema::hasTable('legacy_orders')) {
            self::backfillSnapshots();

            return;
        }
        DB::transaction(function (): void {
            foreach (DB::table('legacy_orders')->orderBy('id')->get() as $order) {
                $orderSubtotal = 0;
                $orderDiscount = 0;
                $orderTotal = 0;
                $payment = (string) Str::uuid();
                $address = (string) Str::uuid();
                $copy = json_decode($order->address, true, flags: JSON_THROW_ON_ERROR);
                DB::table('payments')->insert(['id' => $payment, 'payment_method' => $order->payment_method, 'created_at' => $order->created_at, 'updated_at' => $order->updated_at]);
                DB::table('orderaddresses')->insert(['id' => $address, 'is_default' => false,
                    'recipient_name' => $copy['recipient_name'], 'recipient_phone' => $copy['recipient_phone'],
                    'recipient_city' => $copy['province_city'], 'ward' => $copy['ward'], 'address_detail' => $copy['address_detail']]);
                DB::table('orders')->insert(['id' => $order->id, 'user_id' => $order->user_id, 'payment_id' => $payment,
                    'order_code' => 'DH-'.strtoupper(str_replace('-', '', $order->id)), 'idempotency_key' => $order->idempotency_key,
                    'quote_id' => $order->quote_id, 'created_at' => $order->created_at, 'updated_at' => $order->updated_at]);
                foreach (DB::table('legacy_suborders')->where('order_id', $order->id)->get() as $sub) {
                    $discount = Money::cents((string) $sub->coupon_discount) + Money::cents((string) $sub->points_discount);
                    DB::table('suborders')->insert(['id' => $sub->id, 'order_id' => $sub->order_id, 'shop_id' => $sub->shop_id,
                        'order_address_id' => $address, 'status' => $sub->status === 'COMPLETED' ? 'DELIVERED' : $sub->status,
                        'subtotal' => $sub->subtotal, 'discount_amount' => Money::decimal($discount), 'total_amount' => $sub->total,
                        'points_used' => $sub->points_used, 'points_discount' => $sub->points_discount, 'points_policy' => $sub->points_policy,
                        'created_at' => $sub->created_at, 'updated_at' => $sub->updated_at]);
                    $lines = DB::table('legacy_order_lines')->where('suborder_id', $sub->id)->orderBy('id')->get();
                    $shares = Checkout::allocate($discount, array_values($lines->map(fn ($line) => Money::cents((string) $line->line_total))->all()));
                    foreach ($lines as $index => $line) {
                        DB::table('orderdetails')->insert(['id' => $line->id, 'suborder_id' => $sub->id, 'variant_id' => $line->variant_id,
                            'product_id' => $line->product_id, 'sku' => $line->sku, 'product_name' => $line->product_name,
                            'price' => $line->unit_price, 'original_price' => $line->original_price, 'quantity' => $line->quantity,
                            'discount_amount' => Money::decimal($shares[$index]),
                            'total_amount' => Money::decimal(Money::cents((string) $line->line_total) - $shares[$index])]);
                        if ($sub->status === 'SHIPPING') {
                            // Main consumes physical stock on receipt; keep sellable stock unchanged during conversion.
                            DB::table('inventories')->where('variant_id', $line->variant_id)
                                ->incrementEach(['quantity' => $line->quantity, 'reserved_quantity' => $line->quantity, 'sold_quantity' => -$line->quantity]);
                        }
                    }
                    $active = ! in_array($sub->status, ['CANCELLED', 'RETURNED'], true);
                    if ($active) {
                        $orderSubtotal += Money::cents((string) $sub->subtotal);
                        $orderDiscount += $discount;
                        $orderTotal += Money::cents((string) $sub->total);
                    }
                }
                $statuses = DB::table('suborders')->where('order_id', $order->id)->pluck('status');
                $finished = $statuses->every(fn ($status) => in_array($status, ['DELIVERED', 'CANCELLED', 'RETURNED'], true));
                DB::table('orders')->where('id', $order->id)->update(['subtotal' => Money::decimal($orderSubtotal),
                    'discount_amount' => Money::decimal($orderDiscount), 'total_amount' => Money::decimal($orderTotal),
                    'payment_status' => $finished ? ($statuses->contains('DELIVERED') ? 'PAID' : 'CANCELLED') : 'PENDING']);
            }
            foreach (DB::table('legacy_order_status_history')->orderBy('id')->get() as $event) {
                DB::table('orderstatushistories')->insert(['id' => (string) Str::uuid(), 'suborder_id' => $event->suborder_id,
                    'old_status' => $event->from_status === 'COMPLETED' ? 'DELIVERED' : $event->from_status,
                    'new_status' => $event->to_status === 'COMPLETED' ? 'DELIVERED' : $event->to_status,
                    'changed_by' => $event->actor_id, 'created_at' => $event->created_at]);
            }
            foreach (DB::table('legacy_customer_reviews')->get() as $review) {
                $variant = DB::table('orderdetails')->where('suborder_id', $review->suborder_id)->where('product_id', $review->product_id)->value('variant_id');
                DB::table('productreviews')->insert(['id' => $review->id, 'suborder_id' => $review->suborder_id, 'product_id' => $review->product_id,
                    'variant_id' => $variant, 'user_id' => $review->user_id, 'rating' => $review->rating, 'content' => $review->body,
                    'status' => $review->status, 'moderation_note' => $review->moderation_note, 'created_at' => $review->created_at, 'updated_at' => $review->updated_at]);
            }
            foreach (DB::table('legacy_customer_reviews')->distinct()->pluck('product_id') as $productId) {
                app(ProductReviews::class)->refreshRatings($productId, DB::table('products')->where('id', $productId)->value('shop_id'));
            }
            foreach (DB::table('couponredemtions')->get() as $redemption) {
                if (! DB::table('suborders')->where('id', $redemption->suborder_id)->where('order_id', $redemption->order_id)->exists()) {
                    continue;
                }
                DB::table('ordercouponallocations')->insert(['id' => (string) Str::uuid(), 'coupon_id' => $redemption->coupon_id,
                    'order_id' => $redemption->order_id, 'suborder_id' => $redemption->suborder_id,
                    'discount_amount' => $redemption->discount_amount, 'created_at' => $redemption->redeemed_at]);
            }
        });
        if (Schema::hasTable('flash_reservations')) {
            Schema::table('flash_reservations', function (Blueprint $table): void {
                $table->dropForeign(['order_line_id']);
                $table->foreign('order_line_id')->references('id')->on('orderdetails')->restrictOnDelete();
            });
        }
        foreach (['legacy_customer_reviews', 'legacy_order_status_history', 'legacy_order_lines', 'legacy_suborders', 'legacy_orders'] as $table) {
            Schema::dropIfExists($table);
        }
        self::backfillSnapshots();
    }

    private static function backfillSnapshots(): void
    {
        foreach (DB::table('orderdetails')->whereNull('product_id')->whereNotNull('variant_id')->get(['id', 'variant_id']) as $line) {
            $variant = DB::table('product_variants')->where('id', $line->variant_id)->first(['product_id', 'sku']);
            if ($variant !== null) {
                DB::table('orderdetails')->where('id', $line->id)->update(['product_id' => $variant->product_id, 'sku' => $variant->sku]);
            }
        }
    }
}
