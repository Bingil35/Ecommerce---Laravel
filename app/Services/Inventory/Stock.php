<?php

namespace App\Services\Inventory;

use App\Models\Shop;
use App\Models\User;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use stdClass;

class Stock
{
    public const MAX_QUANTITY = 100_000_000;

    /** @param array{low_stock_threshold?: int|null} $settings */
    public function adjust(Shop $shop, string $variant, User $actor, int $delta, string $reason, array $settings): void
    {
        $query = DB::table('inventories')->where('variant_id', $variant)
            ->whereIn('variant_id', $this->variants($shop)->where('product_variants.status', '<>', 'ARCHIVED')
                ->select('product_variants.id'));

        $this->change($query, $actor, $delta, 0, 'adjustment', $reason, $settings);
    }

    /**
     * Reserve stock inside the checkout transaction, together with order creation.
     * The caller validates purchasability and handles order-level idempotency.
     */
    public function reserveForCheckout(string $variant, int $quantity, User $buyer): void
    {
        if ($quantity < 1 || $quantity > self::MAX_QUANTITY) {
            throw ValidationException::withMessages(['quantity' => 'Số lượng giữ hàng không hợp lệ.']);
        }

        $this->change(
            DB::table('inventories')->where('variant_id', $variant)
                ->whereIn('variant_id', DB::table('product_variants')->where('id', $variant)
                    ->where('status', '<>', 'ARCHIVED')->select('id')),
            $buyer,
            0,
            $quantity,
            'checkout',
            'Giữ hàng khi đặt đơn.',
        );
    }

    /** Trả lại hàng đang giữ khi đơn bị hủy (SCRUM-95). */
    public function releaseReservation(string $variant, int $quantity, User $actor, string $reason): void
    {
        $this->settle($variant, $quantity, $actor, false, 'cancel', $reason);
    }

    /** Giao thành công: trừ hẳn tồn và số đang giữ, cộng số đã bán (SCRUM-95). */
    public function fulfillReservation(string $variant, int $quantity, User $actor, string $reason): void
    {
        $this->settle($variant, $quantity, $actor, true, 'sale', $reason);
    }

    /**
     * Giảm số đang giữ của một đơn đã đặt; khi giao thành công thì trừ luôn tồn và cộng đã bán.
     * Ghi có điều kiện trong một câu UPDATE như change(): không bao giờ làm số âm.
     */
    private function settle(string $variant, int $quantity, User $actor, bool $sold, string $type, string $reason): void
    {
        if ($quantity < 1 || $quantity > self::MAX_QUANTITY) {
            throw ValidationException::withMessages(['quantity' => 'Số lượng không hợp lệ.']);
        }

        DB::transaction(function () use ($variant, $quantity, $actor, $sold, $type, $reason): void {
            $write = DB::table('inventories')->where('variant_id', $variant)->where('reserved_quantity', '>=', $quantity);
            $updated = $sold
                ? $write->where('quantity', '>=', $quantity)
                    ->decrementEach(['reserved_quantity' => $quantity, 'quantity' => $quantity], ['updated_at' => now()])
                : $write->decrement('reserved_quantity', $quantity, ['updated_at' => now()]);

            if ($updated !== 1) {
                throw new RuntimeException('Tồn kho đang giữ không khớp với đơn hàng.');
            }
            if ($sold) {
                DB::table('inventories')->where('variant_id', $variant)->increment('sold_quantity', $quantity);
            }

            $row = DB::table('inventories')->where('variant_id', $variant)->lockForUpdate()->first();
            abort_if($row === null, 404);
            $this->record($row, $actor, $type, $reason, $sold ? -$quantity : 0, -$quantity);
        }, 5);
    }

    /** @param array{low_stock_threshold?: int|null} $settings */
    private function change(Builder $inventory, User $actor, int $delta, int $reserve, string $type, string $reason, array $settings = []): void
    {
        DB::transaction(function () use ($inventory, $actor, $delta, $reserve, $type, $reason, $settings): void {
            $write = clone $inventory;
            $values = $settings + ['updated_at' => now()];
            $required = $reserve - $delta;

            // Make the guarded write the first stock operation. The database
            // checks the current row after any competing writer has finished.
            if ($required > 0) {
                $write->whereRaw('quantity >= reserved_quantity + ?', [$required]);
            }

            if ($delta > 0) {
                $write->where('quantity', '<=', self::MAX_QUANTITY - $delta);
            } elseif ($delta === 0 && $reserve === 0) {
                $threshold = $settings['low_stock_threshold'] ?? null;
                $write->where(function (Builder $query) use ($threshold): void {
                    if ($threshold === null) {
                        $query->whereNotNull('low_stock_threshold');
                    } else {
                        $query->whereNull('low_stock_threshold')->orWhere('low_stock_threshold', '<>', $threshold);
                    }
                });
            }

            $updated = match (true) {
                $delta > 0 => $write->increment('quantity', $delta, $values),
                $delta < 0 => $write->decrement('quantity', abs($delta), $values),
                $reserve > 0 => $write->increment('reserved_quantity', $reserve, $values),
                default => $write->update($values),
            };
            $row = $inventory->lockForUpdate()->first();
            abort_if($row === null, 404);

            if ($updated === 0) {
                if ($delta === 0 && $reserve === 0) {
                    return;
                }

                if ($delta > 0) {
                    throw ValidationException::withMessages(['delta' => 'Số lượng tồn kho vượt giới hạn.']);
                }

                throw ValidationException::withMessages([
                    $reserve > 0 ? 'quantity' : 'delta' => 'Không đủ tồn khả dụng.',
                ]);
            }

            $this->record($row, $actor, $type, $reason, $delta, $reserve);
        }, 5);
    }

    public function initialize(string $variant, int $quantity, User $actor, bool $fromImport = true): void
    {
        // Catalog import creates the variant and its opening balance in one transaction.
        $inventory = [
            'id' => (string) Str::uuid(),
            'variant_id' => $variant,
            'quantity' => $quantity,
            'reserved_quantity' => 0,
            'low_stock_threshold' => null,
        ];
        DB::table('inventories')->insert($inventory + ['updated_at' => now()]);

        if ($quantity > 0) {
            $this->record((object) $inventory, $actor, $fromImport ? 'import' : 'adjustment',
                $fromImport ? 'Tồn đầu kỳ từ tệp nhập sản phẩm.' : 'Tồn đầu kỳ khi tạo biến thể.', $quantity, 0);
        }
    }

    public function variants(Shop $shop): Builder
    {
        return DB::table('product_variants')
            ->join('products', 'products.id', '=', 'product_variants.product_id')
            ->where('products.shop_id', $shop->id);
    }

    private function record(stdClass $stock, User $actor, string $type, string $reason, int $delta, int $reserve): void
    {
        DB::table('inventory_movements')->insert([
            'variant_id' => $stock->variant_id,
            'actor_id' => $actor->id,
            'actor_name' => $actor->name,
            'type' => $type,
            'reason' => $reason,
            'quantity_before' => $stock->quantity - $delta,
            'quantity_after' => $stock->quantity,
            'reserved_before' => $stock->reserved_quantity - $reserve,
            'reserved_after' => $stock->reserved_quantity,
            'low_stock_threshold' => $stock->low_stock_threshold,
            'created_at' => now(),
        ]);
    }
}
