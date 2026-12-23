<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Lượt theo dõi cửa hàng theo "Danh sách bảng" (SCRUM-86/87): một user chỉ theo dõi một shop một lần.
 * shops.followers_count (đã có từ trước) là cột đếm phi chuẩn hóa, được cập nhật cùng transaction
 * với việc thêm/xóa dòng ở đây. Như giỏ hàng, khóa ngoại để NOT NULL và xóa theo shop/tài khoản.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('shopfollowers', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('shop_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->timestamp('created_at')->nullable();
            $table->unique(['shop_id', 'user_id']);
            $table->index('user_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('shopfollowers');
    }
};
