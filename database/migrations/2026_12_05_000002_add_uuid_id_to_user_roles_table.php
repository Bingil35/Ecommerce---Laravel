<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * Đưa user_roles về đúng lược đồ: khóa chính là id CHAR(36) UUID,
 * cặp (user_id, role_id) chuyển thành ràng buộc unique.
 *
 * Thứ tự các bước có chủ ý: unique (user_id, role_id) được tạo TRƯỚC khi bỏ khóa chính
 * ghép, để khóa ngoại user_id trên MySQL luôn có index đi kèm.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('user_roles', function (Blueprint $table) {
            $table->uuid('id')->nullable()->first();
        });

        DB::table('user_roles')->whereNull('id')->orderBy('user_id')->orderBy('role_id')
            ->get(['user_id', 'role_id'])
            ->each(fn (object $row) => DB::table('user_roles')
                ->where('user_id', $row->user_id)
                ->where('role_id', $row->role_id)
                ->update(['id' => (string) Str::uuid()]));

        Schema::table('user_roles', function (Blueprint $table) {
            $table->unique(['user_id', 'role_id']);
        });

        Schema::table('user_roles', function (Blueprint $table) {
            $table->dropPrimary(['user_id', 'role_id']);
        });

        Schema::table('user_roles', function (Blueprint $table) {
            $table->uuid('id')->nullable(false)->change();
            $table->primary('id');
        });
    }

    public function down(): void
    {
        Schema::table('user_roles', function (Blueprint $table) {
            $table->dropPrimary(['id']);
        });

        Schema::table('user_roles', function (Blueprint $table) {
            $table->primary(['user_id', 'role_id']);
        });

        Schema::table('user_roles', function (Blueprint $table) {
            $table->dropUnique(['user_id', 'role_id']);
            $table->dropColumn('id');
        });
    }
};
