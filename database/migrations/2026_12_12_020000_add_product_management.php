<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('products', function (Blueprint $table) {
            $table->unsignedInteger('revision')->default(1);
            $table->text('review_note')->nullable();
            $table->index(['shop_id', 'status']);
        });
        Schema::table('product_variants', function (Blueprint $table) {
            $table->decimal('compare_at_price', 14, 2)->nullable();
        });
        Schema::create('product_media', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('product_id')->constrained()->cascadeOnDelete();
            $table->string('path')->unique();
            $table->string('type', 10);
            $table->unsignedSmallInteger('sort_order');
            $table->boolean('is_cover')->default(false);
            $table->index(['product_id', 'sort_order']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('product_media');
        Schema::table('product_variants', fn (Blueprint $table) => $table->dropColumn('compare_at_price'));
        Schema::table('products', function (Blueprint $table) {
            $table->dropIndex(['shop_id', 'status']);
            $table->dropColumn(['revision', 'review_note']);
        });
    }
};
