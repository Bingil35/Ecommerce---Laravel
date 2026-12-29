<?php

namespace App\Services\Orders;

use App\Events\SuborderTransitioned;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use stdClass;

class OrderLifecycle
{
    public function transition(User $actor, string $id, string $to): void
    {
        DB::transaction(function () use ($actor, $id, $to): void {
            // SQLite must become a writer before the first read, otherwise two
            // cancellations can deadlock while upgrading their shared snapshots.
            if (DB::getDriverName() === 'sqlite') {
                Checkout::lockBuyer($actor->id);
            }
            $found = DB::table('suborders as s')->join('orders as o', 'o.id', '=', 's.order_id')->where('s.id', $id)->first(['o.user_id']);
            abort_if($found === null, 404);
            if ($found->user_id !== null) {
                Checkout::lockBuyer((int) $found->user_id);
            }
            $sub = DB::table('suborders')->where('id', $id)->lockForUpdate()->first();
            abort_if($sub === null, 404);
            $admin = $actor->hasRole('ADMIN');
            $owner = $actor->hasRole('SHOP_OWNER') && DB::table('shops')->where('id', $sub->shop_id)->where('owner_user_id', $actor->id)->exists();
            $buyer = (int) $found->user_id === $actor->id;
            // Authorization is checked even for a retry of a terminal status.
            abort_unless($admin || $owner || ($buyer && $to === 'CANCELLED'), 403);
            $from = $sub->status === 'DELIVERED' ? 'COMPLETED' : (string) $sub->status;
            if ($from === $to) {
                return;
            }
            $allowed = match ($to) {
                'CONFIRMED' => ($admin || $owner) && $from === 'PENDING',
                'SHIPPING' => ($admin || $owner) && $from === 'CONFIRMED',
                'COMPLETED' => ($admin || $owner) && $from === 'SHIPPING',
                'CANCELLED' => (($admin || $owner) && in_array($from, ['PENDING', 'CONFIRMED'], true)) || ($buyer && $from === 'PENDING'),
                'RETURNED' => $admin && $from === 'COMPLETED',
                default => false,
            };
            abort_unless($allowed, 409, 'Không thể chuyển trạng thái đơn hàng.');
            if (in_array($to, ['COMPLETED', 'CANCELLED', 'RETURNED'], true)) {
                foreach (DB::table('orderdetails')->where('suborder_id', $id)->whereNotNull('variant_id')->orderBy('variant_id')->get() as $line) {
                    $this->inventory($actor, $line, $to);
                }
            }
            if (in_array($to, ['CANCELLED', 'RETURNED'], true)) {
                foreach (DB::table('couponredemtions')->where('suborder_id', $id)->whereNull('released_at')->orderBy('coupon_id')->get() as $redemption) {
                    // Keep the immutable redemption reference and release the counter once.
                    DB::table('coupons')->where('id', $redemption->coupon_id)->where('used_count', '>', 0)->decrement('used_count');
                    DB::table('couponredemtions')->where('id', $redemption->id)->update(['released_at' => now()]);
                }
            }
            DB::table('suborders')->where('id', $id)->update(['status' => $to === 'COMPLETED' ? 'DELIVERED' : $to, 'updated_at' => now()]);
            DB::table('orderstatushistories')->insert(['id' => (string) Str::uuid(), 'suborder_id' => $id, 'changed_by' => $actor->id,
                'old_status' => $from === 'COMPLETED' ? 'DELIVERED' : $from, 'new_status' => $to === 'COMPLETED' ? 'DELIVERED' : $to, 'created_at' => now()]);
            OrderTotals::refresh($sub->order_id);
            event(new SuborderTransitioned($id, $from, $to));
        }, 5);
    }

    private function inventory(User $actor, stdClass $line, string $to): void
    {
        $row = DB::table('inventories')->where('variant_id', $line->variant_id)->lockForUpdate()->first();
        abort_if($row === null, 409, 'Không tìm thấy tồn kho.');
        $quantity = (int) $line->quantity;
        $delta = $to === 'COMPLETED' ? -$quantity : ($to === 'RETURNED' ? $quantity : 0);
        $reserved = $to === 'RETURNED' ? 0 : -$quantity;
        abort_if((int) $row->quantity + $delta < 0 || (int) $row->reserved_quantity + $reserved < 0, 409, 'Tồn kho không hợp lệ.');
        DB::table('inventories')->where('id', $row->id)->update([
            'quantity' => (int) $row->quantity + $delta, 'reserved_quantity' => (int) $row->reserved_quantity + $reserved,
            'sold_quantity' => (int) $row->sold_quantity + ($to === 'COMPLETED' ? $quantity : ($to === 'RETURNED' ? -$quantity : 0)), 'updated_at' => now(),
        ]);
        DB::table('inventory_movements')->insert(['variant_id' => $line->variant_id, 'actor_id' => $actor->id, 'actor_name' => $actor->name,
            'type' => strtolower($to), 'reason' => 'Đơn hàng '.$line->suborder_id, 'quantity_before' => $row->quantity, 'quantity_after' => (int) $row->quantity + $delta,
            'reserved_before' => $row->reserved_quantity, 'reserved_after' => (int) $row->reserved_quantity + $reserved,
            'low_stock_threshold' => $row->low_stock_threshold, 'created_at' => now()]);
    }
}
