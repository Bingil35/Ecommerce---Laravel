<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Lịch sử sản phẩm đã xem theo "Danh sách bảng" (SCRUM-86/87): bảng recentlyviewedproduct (số ít),
 * mỗi user tối đa một dòng cho mỗi sản phẩm. Như giỏ hàng, khóa ngoại để NOT NULL và xóa theo
 * tài khoản/sản phẩm. viewed_at lưu tới mili giây để thứ tự "xem gần nhất" đúng cả khi xem
 * nhiều sản phẩm trong cùng một giây; view_seq là số thứ tự lượt xem tăng dần theo user, phân định
 * các lượt xem trùng mili giây. Index (user_id, viewed_at, view_seq) phục vụ liệt kê và cắt bớt.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('recentlyviewedproduct', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('product_id')->constrained('products')->cascadeOnDelete();
            $table->dateTime('viewed_at', 3)->nullable();
            $table->unsignedBigInteger('view_seq')->default(0);
            $table->unique(['user_id', 'product_id']);
            $table->index('product_id');
            $table->index(['user_id', 'viewed_at', 'view_seq']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('recentlyviewedproduct');
    }
};
