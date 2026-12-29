<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Đánh giá sản phẩm, lượt thích và phản hồi của shop (SCRUM-98), theo "Danh sách bảng": productreviews,
 * productreviewlikes, reviewreplies. Điểm trung bình/số lượt đánh giá lưu sẵn ở products và shops.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('productreviews', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->unsignedTinyInteger('rating')->default(0);
            $table->foreignUuid('product_id')->nullable()->constrained('products')->cascadeOnDelete();
            $table->foreignUuid('variant_id')->nullable()->constrained('product_variants')->nullOnDelete();
            // Đánh giá vẫn giữ khi tài khoản bị xóa (hiện là "Người dùng đã xóa"), giống đơn hàng.
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignUuid('suborder_id')->nullable()->constrained('suborders')->nullOnDelete();
            $table->text('content')->nullable();
            $table->timestamps();

            // Một khách đánh giá mỗi biến thể trong mỗi đơn con tối đa một lần.
            $table->unique(['user_id', 'variant_id', 'suborder_id']);
            $table->index(['product_id', 'created_at']);
            $table->index(['product_id', 'rating']);
        });

        Schema::create('productreviewlikes', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('review_id')->constrained('productreviews')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->timestamp('created_at')->nullable();

            // Một người chỉ thích một đánh giá một lần: thích lại không tạo thêm dòng.
            $table->unique(['review_id', 'user_id']);
        });

        Schema::create('reviewreplies', function (Blueprint $table) {
            $table->uuid('id')->primary();
            // Mỗi đánh giá có tối đa một phản hồi của shop.
            $table->foreignUuid('review_id')->unique()->constrained('productreviews')->cascadeOnDelete();
            $table->foreignUuid('shop_id')->nullable()->constrained('shops')->nullOnDelete();
            $table->text('content');
            $table->timestamp('created_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('reviewreplies');
        Schema::dropIfExists('productreviewlikes');
        Schema::dropIfExists('productreviews');
    }
};
