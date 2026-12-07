<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Bảng đánh dấu: chỉ tồn tại khi chính migration này đã tạo bảng sessions,
     * để down() không xóa nhầm bảng sessions có sẵn từ trước.
     */
    private const MARKER_TABLE = 'sessions_created_by_session_connection_migration';

    /**
     * Khi SESSION_CONNECTION trỏ sang DB khác, bảng sessions phải nằm ở DB đó.
     * Không làm gì nếu session dùng kết nối mặc định (bảng đã có từ migration gốc).
     */
    public function up(): void
    {
        $connection = config('session.connection');
        $sessionTable = config('session.table', 'sessions');

        if ($connection === null || Schema::connection($connection)->hasTable($sessionTable)) {
            return;
        }

        $schema = Schema::connection($connection);

        $schema->create($sessionTable, function (Blueprint $table) {
            $table->string('id')->primary();
            $table->foreignId('user_id')->nullable()->index();
            $table->string('ip_address', 45)->nullable();
            $table->text('user_agent')->nullable();
            $table->longText('payload');
            $table->integer('last_activity')->index();
        });

        $schema->create(self::MARKER_TABLE, function (Blueprint $table) {
            $table->id();
            $table->string('table_name');
        });

        DB::connection($connection)->table(self::MARKER_TABLE)->insert(['table_name' => $sessionTable]);
    }

    /**
     * Chỉ xóa bảng sessions nếu migration này đã tạo nó (có bảng đánh dấu).
     */
    public function down(): void
    {
        $connection = config('session.connection');

        if ($connection === null) {
            return;
        }

        $schema = Schema::connection($connection);

        if (! $schema->hasTable(self::MARKER_TABLE)) {
            return;
        }

        $createdTable = $schema->hasColumn(self::MARKER_TABLE, 'table_name')
            ? DB::connection($connection)->table(self::MARKER_TABLE)->value('table_name')
            : null;

        if ($createdTable !== null) {
            $schema->dropIfExists($createdTable);
        }

        $schema->drop(self::MARKER_TABLE);
    }
};
