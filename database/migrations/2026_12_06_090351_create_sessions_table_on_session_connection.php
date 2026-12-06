<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Khi SESSION_CONNECTION trỏ sang DB khác, bảng sessions phải nằm ở DB đó.
     * Không làm gì nếu session dùng kết nối mặc định (bảng đã có từ migration gốc).
     */
    public function up(): void
    {
        $connection = config('session.connection');

        if ($connection === null || Schema::connection($connection)->hasTable(config('session.table', 'sessions'))) {
            return;
        }

        Schema::connection($connection)->create(config('session.table', 'sessions'), function (Blueprint $table) {
            $table->string('id')->primary();
            $table->foreignId('user_id')->nullable()->index();
            $table->string('ip_address', 45)->nullable();
            $table->text('user_agent')->nullable();
            $table->longText('payload');
            $table->integer('last_activity')->index();
        });
    }

    public function down(): void
    {
        $connection = config('session.connection');

        if ($connection !== null) {
            Schema::connection($connection)->dropIfExists(config('session.table', 'sessions'));
        }
    }
};
