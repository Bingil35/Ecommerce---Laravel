<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

return new class extends Migration
{
    public function up(): void
    {
        DB::table('product_variants')
            ->leftJoin('inventories', 'inventories.variant_id', '=', 'product_variants.id')
            ->whereNull('inventories.id')
            ->select('product_variants.id')
            ->chunkById(200, function (Collection $variants): void {
                $rows = $variants->map(fn ($variant) => [
                    'id' => (string) Str::uuid(),
                    'variant_id' => $variant->id,
                    'updated_at' => now(),
                ]);

                DB::table('inventories')->insertOrIgnore($rows->all());
            }, 'product_variants.id', 'id');

        Schema::create('inventory_movements', function (Blueprint $table) {
            $table->id();
            $table->foreignUuid('variant_id')->constrained('product_variants')->cascadeOnDelete();
            $table->foreignId('actor_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('actor_name');
            $table->string('type', 30);
            $table->string('reason', 500);
            $table->unsignedInteger('quantity_before');
            $table->unsignedInteger('quantity_after');
            $table->unsignedInteger('reserved_before');
            $table->unsignedInteger('reserved_after');
            $table->unsignedInteger('low_stock_threshold')->nullable();
            $table->timestamp('created_at');
            $table->index(['variant_id', 'id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('inventory_movements');
    }
};
