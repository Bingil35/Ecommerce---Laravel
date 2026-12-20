<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Danh sách yêu thích theo "Danh sách bảng" (SCRUM-86): mỗi tài khoản một wishlist, không lặp sản phẩm.
 * Như giỏ hàng, khóa ngoại để NOT NULL vì dòng không có chủ/sản phẩm thì vô nghĩa; xóa tài khoản
 * hoặc sản phẩm thì xóa luôn dòng yêu thích liên quan. wishlistitems chỉ có created_at.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('wishlists', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignId('user_id')->unique()->constrained()->cascadeOnDelete();
            $table->timestamps();
        });

        Schema::create('wishlistitems', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('wishlist_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('product_id')->constrained('products')->cascadeOnDelete();
            $table->timestamp('created_at')->nullable();
            $table->unique(['wishlist_id', 'product_id']);
            $table->index('product_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('wishlistitems');
        Schema::dropIfExists('wishlists');
    }
};
