<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('checkout_quotes', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->json('input');
            $table->char('fingerprint', 64);
            $table->dateTime('expires_at');
        });
        Schema::create('orders', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('idempotency_key', 100);
            $table->uuid('quote_id');
            $table->json('address');
            $table->string('payment_method')->default('COD');
            $table->decimal('total', 18, 2);
            $table->timestamps();
            $table->unique(['user_id', 'idempotency_key']);
            $table->unique('quote_id');
        });
        Schema::create('suborders', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('order_id')->constrained()->restrictOnDelete();
            $table->foreignUuid('shop_id')->constrained()->restrictOnDelete();
            $table->string('status', 30)->default('PENDING');
            $table->decimal('subtotal', 18, 2);
            $table->decimal('coupon_discount', 18, 2)->default(0);
            $table->decimal('total', 18, 2);
            $table->timestamps();
            $table->index(['shop_id', 'status']);
        });
        Schema::create('order_lines', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('suborder_id')->constrained()->restrictOnDelete();
            $table->foreignUuid('variant_id')->constrained('product_variants')->restrictOnDelete();
            $table->foreignUuid('product_id')->constrained('products')->restrictOnDelete();
            $table->string('product_name');
            $table->string('sku');
            $table->unsignedInteger('quantity');
            $table->decimal('unit_price', 18, 2);
            $table->decimal('line_total', 18, 2);
        });
        Schema::create('order_status_history', function (Blueprint $table): void {
            $table->id();
            $table->foreignUuid('suborder_id')->constrained()->restrictOnDelete();
            $table->foreignId('actor_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('from_status', 30)->nullable();
            $table->string('to_status', 30);
            $table->dateTime('created_at');
        });
        Schema::create('customer_reviews', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('suborder_id')->constrained()->restrictOnDelete();
            $table->foreignUuid('product_id')->constrained('products')->restrictOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->unsignedTinyInteger('rating');
            $table->text('body');
            $table->string('status', 30)->default('PENDING');
            $table->text('moderation_note')->nullable();
            $table->timestamps();
            $table->unique(['suborder_id', 'product_id']);
            $table->index(['product_id', 'status']);
        });
        Schema::table('couponredemtions', function (Blueprint $table): void {
            $table->dateTime('released_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('couponredemtions', fn (Blueprint $table) => $table->dropColumn('released_at'));
        foreach (['customer_reviews', 'order_status_history', 'order_lines', 'suborders', 'orders', 'checkout_quotes'] as $name) {
            Schema::dropIfExists($name);
        }
    }
};
