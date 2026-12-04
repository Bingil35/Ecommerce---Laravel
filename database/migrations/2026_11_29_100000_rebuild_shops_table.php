<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Xây lại bảng shops theo "Danh sách bảng" (SCRUM-106 / SCRUM-107).
 *
 * Migration phân quyền tạo tạm bảng shops tối giản (id số, cột name). Tài liệu dùng UUID cho mọi bảng
 * nghiệp vụ và các bảng sau (products, suborders, coupons, subcarts, conversations...) đều có
 * shop_id CHAR(36) trỏ vào shops.id, nên bảng được tạo lại ngay khi còn trống và chưa bị tham chiếu.
 *
 * Khác tài liệu có chủ ý: owner_user_id, shop_name và slug là NOT NULL vì cửa hàng nào cũng phải có
 * chủ, tên và đường dẫn công khai.
 */
return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::dropIfExists('shops');

        Schema::create('shops', function (Blueprint $table) {
            $table->uuid('id')->primary();
            // Mỗi tài khoản chỉ sở hữu một cửa hàng.
            $table->foreignId('owner_user_id')->unique()->constrained('users')->cascadeOnDelete();
            $table->string('shop_name');
            $table->string('slug')->unique();
            $table->text('logo_url')->nullable();
            $table->text('banner_url')->nullable();
            $table->string('phone')->nullable();
            $table->string('email')->nullable();
            $table->text('address')->nullable();
            $table->string('address_province')->nullable();
            $table->string('address_ward')->nullable();
            $table->text('address_detail')->nullable();
            $table->decimal('rating_average', 18, 2)->default(0);
            $table->integer('rating_count')->default(0);
            $table->integer('followers_count')->default(0);
            $table->string('status', 30)->default('PENDING')->index();
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations: trả lại bảng shops tối giản như migration phân quyền đã tạo.
     */
    public function down(): void
    {
        Schema::dropIfExists('shops');

        Schema::create('shops', function (Blueprint $table) {
            $table->id();
            $table->foreignId('owner_user_id')->constrained('users')->cascadeOnDelete();
            $table->string('name');
            $table->timestamps();
        });
    }
};
