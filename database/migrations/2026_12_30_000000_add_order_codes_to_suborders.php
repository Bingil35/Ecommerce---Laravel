<?php

use App\Services\Orders\OrderCode;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('suborders', 'order_code')) {
            Schema::table('suborders', function (Blueprint $table): void {
                $table->string('order_code', 32)->nullable()->unique();
            });
        }
        DB::transaction(function (): void {
            DB::table('suborders')->whereNull('order_code')->orderBy('id')->chunkById(200, function ($orders): void {
                foreach ($orders as $order) {
                    DB::table('suborders')->where('id', $order->id)->update(['order_code' => OrderCode::generate($order->created_at)]);
                }
            });
        });
    }

    public function down(): void
    {
        Schema::table('suborders', function (Blueprint $table): void {
            $table->dropUnique(['order_code']);
            $table->dropColumn('order_code');
        });
    }
};
