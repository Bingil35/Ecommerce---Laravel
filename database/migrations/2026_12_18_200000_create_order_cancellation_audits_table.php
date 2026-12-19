<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Hồ sơ kiểm toán khi khách hủy đơn con, theo "Danh sách bảng" (SCRUM-95).
 * Các cột giảm giá "giữ lại" dành cho voucher toàn sàn (SCRUM-146); hiện voucher shop được hoàn lượt nên ghi 0.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ordercancellationaudits', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->decimal('coupon_discount_retained', 18, 2)->default(0);
            $table->integer('window_count')->default(1);
            $table->string('risk_level', 30)->default('LEVEL_1');
            $table->bigInteger('minutes_to_cancel')->default(0);
            $table->integer('weekly_event_count')->default(1);
            $table->integer('monthly_event_count')->default(1);
            $table->decimal('retained_discount_7d', 18, 2)->default(0);
            $table->decimal('retained_discount_30d', 18, 2)->default(0);
            $table->integer('risk_score')->default(0);
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignUuid('order_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignUuid('suborder_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignUuid('coupon_id')->nullable()->constrained()->nullOnDelete();
            $table->text('cancellation_reason')->nullable();
            $table->string('event_key')->nullable()->unique();
            $table->timestamp('created_at')->nullable();
            $table->index(['user_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ordercancellationaudits');
    }
};
