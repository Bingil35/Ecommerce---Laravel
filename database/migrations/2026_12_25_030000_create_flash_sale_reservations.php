<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('flash_reservations', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('order_line_id')->unique()->constrained('order_lines')->restrictOnDelete();
            $table->foreignUuid('offer_id')->constrained('flash_offers')->restrictOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->unsignedInteger('quantity');
            $table->dateTime('created_at');
            $table->dateTime('released_at')->nullable();
            $table->index(['offer_id', 'user_id']);
        });
        Schema::table('order_lines', fn (Blueprint $table) => $table->decimal('original_price', 18, 2)->nullable());
    }

    public function down(): void
    {
        Schema::table('order_lines', fn (Blueprint $table) => $table->dropColumn('original_price'));
        Schema::dropIfExists('flash_reservations');
    }
};
