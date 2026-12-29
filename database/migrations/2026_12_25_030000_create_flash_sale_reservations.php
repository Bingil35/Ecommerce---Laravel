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
            $table->foreignUuid('order_line_id')->unique()->constrained('orderdetails')->restrictOnDelete();
            $table->foreignUuid('offer_id')->constrained('flash_offers')->restrictOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->unsignedInteger('quantity');
            $table->dateTime('created_at');
            $table->dateTime('released_at')->nullable();
            $table->index(['offer_id', 'user_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('flash_reservations');
    }
};
