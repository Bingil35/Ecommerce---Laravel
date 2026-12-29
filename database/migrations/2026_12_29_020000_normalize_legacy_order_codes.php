<?php

use App\Services\Orders\OrderCode;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::transaction(function (): void {
            foreach (DB::table('orders')->whereLike('order_code', 'DH-%')->orderBy('id')->lockForUpdate()->get(['id', 'order_code', 'created_at']) as $order) {
                // Only replace codes created by the legacy upgrade; keep existing business codes and UUID references.
                if ($order->order_code === 'DH-'.strtoupper(str_replace('-', '', $order->id))) {
                    DB::table('orders')->where('id', $order->id)->update(['order_code' => OrderCode::generate($order->created_at)]);
                }
            }
        });
    }

    public function down(): void
    {
        // Keep customer-visible codes stable after they have been issued.
    }
};
