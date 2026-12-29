<?php

namespace App\Services\Orders;

use App\Services\Vouchers\VoucherMoney as Money;
use Illuminate\Support\Facades\DB;

class OrderTotals
{
    public static function refresh(string $order): void
    {
        $subtotal = 0;
        $discount = 0;
        $total = 0;
        $finished = true;
        $delivered = false;
        foreach (DB::table('suborders')->where('order_id', $order)->get() as $sub) {
            $finished = $finished && in_array($sub->status, ['DELIVERED', 'CANCELLED', 'RETURNED'], true);
            $delivered = $delivered || $sub->status === 'DELIVERED';
            if (! in_array($sub->status, ['CANCELLED', 'RETURNED'], true)) {
                $subtotal += Money::cents((string) $sub->subtotal);
                $discount += Money::cents((string) $sub->discount_amount);
                $total += Money::cents((string) $sub->total_amount);
            }
        }
        DB::table('orders')->where('id', $order)->update(['subtotal' => Money::decimal($subtotal),
            'discount_amount' => Money::decimal($discount), 'total_amount' => Money::decimal($total),
            'payment_status' => $finished ? ($delivered ? 'PAID' : 'CANCELLED') : 'PENDING', 'updated_at' => now()]);
    }
}
