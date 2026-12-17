<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('coupons', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('shop_id')->nullable()->constrained('shops')->restrictOnDelete();
            $table->string('code', 30)->unique();
            $table->string('scope', 30)->default('SHOP');
            $table->string('discount_type', 30);
            $table->unsignedInteger('discount_value');
            $table->decimal('minimum_order', 18, 2)->nullable();
            $table->decimal('maximum_discount', 18, 2)->nullable();
            $table->unsignedInteger('usage_limit')->nullable();
            $table->unsignedInteger('used_count')->default(0);
            $table->dateTime('start_at')->nullable();
            $table->dateTime('end_at')->nullable();
            $table->string('status', 30)->default('ACTIVE');
            $table->unsignedInteger('revision')->default(1);
            $table->timestamps();
            $table->index(['shop_id', 'scope', 'created_at']);
        });

        // Keep the documented table name. Orders belong to the checkout module;
        // its migration can add the order/suborder foreign keys when those tables exist.
        Schema::create('couponredemtions', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('coupon_id')->constrained('coupons')->restrictOnDelete();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->uuid('order_id')->index();
            $table->uuid('suborder_id')->index();
            $table->decimal('order_subtotal', 18, 2);
            $table->decimal('discount_amount', 18, 2);
            $table->dateTime('redeemed_at');
            $table->unique(['coupon_id', 'suborder_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('couponredemtions');
        Schema::dropIfExists('coupons');
    }
};
