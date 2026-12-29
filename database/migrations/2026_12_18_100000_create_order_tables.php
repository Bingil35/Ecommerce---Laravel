<?php

use App\Services\Orders\LegacyCommerceUpgrade;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Đơn hàng và thanh toán theo "Danh sách bảng" (SCRUM-91): đơn tổng, đơn con theo shop, dòng hàng,
 * địa chỉ chụp lại lúc đặt, thanh toán COD, lịch sử trạng thái và phân bổ voucher.
 *
 * Khác tài liệu có chủ ý: các khóa ngoại bắt buộc để NOT NULL (đơn con luôn thuộc một đơn và một shop,
 * dòng hàng luôn thuộc một đơn con). user_id, variant_id, changed_by để nullable và set null khi xóa,
 * để lịch sử đơn hàng còn nguyên sau khi xóa tài khoản hoặc sản phẩm.
 * Các cột vận chuyển và thanh toán trực tuyến (Optional) chưa thêm.
 *
 * couponredemtions (SCRUM-122) giữ order_id/suborder_id không có khóa ngoại như hiện tại: checkout ghi đơn
 * và lượt dùng voucher trong cùng một transaction nên luôn khớp; thêm khóa ngoại cần sửa test của SCRUM-122.
 */
return new class extends Migration
{
    public function up(): void
    {
        LegacyCommerceUpgrade::archive();
        Schema::create('payments', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('payment_method', 30)->default('COD');
            $table->timestamps();
        });

        Schema::create('orders', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->decimal('subtotal', 18, 2)->default(0);
            $table->decimal('discount_amount', 18, 2)->default(0);
            $table->decimal('total_amount', 18, 2)->default(0);
            $table->string('payment_status', 30)->default('PENDING');
            $table->foreignId('user_id')->nullable()->constrained(indexName: 'canonical_orders_user_fk')->nullOnDelete();
            $table->foreignUuid('payment_id')->nullable()->constrained()->nullOnDelete();
            $table->string('order_code')->unique();
            $table->timestamps();
            $table->index(['user_id', 'created_at']);
        });

        Schema::create('orderaddresses', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->boolean('is_default')->default(false);
            $table->string('recipient_name')->nullable();
            $table->string('recipient_phone')->nullable();
            $table->string('recipient_city')->nullable();
            $table->string('ward')->nullable();
            $table->text('address_detail')->nullable();
        });

        Schema::create('suborders', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->decimal('subtotal', 18, 2)->default(0);
            $table->decimal('discount_amount', 18, 2)->default(0);
            $table->decimal('total_amount', 18, 2)->default(0);
            $table->string('status', 30)->default('PENDING');
            $table->foreignUuid('order_id')->constrained(indexName: 'canonical_suborders_order_fk')->cascadeOnDelete();
            $table->foreignUuid('shop_id')->constrained(indexName: 'canonical_suborders_shop_fk')->restrictOnDelete();
            $table->foreignUuid('order_address_id')->constrained('orderaddresses')->restrictOnDelete();
            $table->decimal('shipping_fee', 18, 2)->default(0);
            $table->timestamps();
            $table->index(['shop_id', 'status', 'created_at']);
        });

        Schema::create('orderdetails', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->decimal('price', 18, 2)->default(0);
            $table->integer('quantity')->default(0);
            $table->decimal('discount_amount', 18, 2)->default(0);
            $table->decimal('total_amount', 18, 2)->default(0);
            $table->foreignUuid('suborder_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('variant_id')->nullable()->constrained('product_variants')->nullOnDelete();
            $table->string('product_name');
        });

        Schema::create('orderstatushistories', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('suborder_id')->constrained()->cascadeOnDelete();
            $table->string('old_status', 30)->nullable();
            $table->string('new_status', 30);
            $table->foreignId('changed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('note')->nullable();
            $table->timestamp('created_at')->nullable();
            $table->index(['suborder_id', 'created_at']);
        });

        Schema::create('ordercouponallocations', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->decimal('discount_amount', 18, 2)->default(0);
            $table->foreignUuid('coupon_id')->constrained()->restrictOnDelete();
            $table->foreignUuid('order_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('suborder_id')->constrained()->cascadeOnDelete();
            $table->timestamp('created_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ordercouponallocations');
        Schema::dropIfExists('orderstatushistories');
        Schema::dropIfExists('orderdetails');
        Schema::dropIfExists('suborders');
        Schema::dropIfExists('orderaddresses');
        Schema::dropIfExists('orders');
        Schema::dropIfExists('payments');
    }
};
