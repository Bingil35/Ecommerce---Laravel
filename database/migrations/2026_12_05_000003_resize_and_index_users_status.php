<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * users.status theo lược đồ: VARCHAR(20), mặc định ACTIVE, có index
 * (lọc tài khoản theo trạng thái trong trang quản trị).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('status', 20)->default('ACTIVE')->change();
            $table->index('status');
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropIndex(['status']);
            $table->string('status')->default('ACTIVE')->change();
        });
    }
};
