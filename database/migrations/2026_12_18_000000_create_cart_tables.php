<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Giỏ hàng theo "Danh sách bảng" (SCRUM-91): mỗi tài khoản một giỏ, chia giỏ con theo shop,
 * mỗi giỏ con không lặp biến thể. Khóa ngoại để NOT NULL vì dòng giỏ không có chủ, shop hay biến thể
 * thì không dùng được; xóa tài khoản/shop/biến thể thì xóa luôn phần giỏ liên quan.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('carts', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignId('user_id')->unique()->constrained()->cascadeOnDelete();
            $table->timestamps();
        });

        Schema::create('subcarts', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('cart_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('shop_id')->constrained()->cascadeOnDelete();
            $table->timestamps();
            $table->unique(['cart_id', 'shop_id']);
            $table->index('shop_id');
        });

        Schema::create('cartdetails', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->unsignedInteger('quantity')->default(0);
            $table->foreignUuid('subcart_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('variant_id')->constrained('product_variants')->cascadeOnDelete();
            $table->timestamps();
            $table->unique(['subcart_id', 'variant_id']);
            $table->index('variant_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('cartdetails');
        Schema::dropIfExists('subcarts');
        Schema::dropIfExists('carts');
    }
};
