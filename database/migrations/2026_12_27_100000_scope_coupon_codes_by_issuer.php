<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // NULL shop IDs would allow duplicate platform codes in a normal composite index.
        Schema::table('coupons', function (Blueprint $table) {
            $table->string('issuer_key', 36)->virtualAs("CASE WHEN scope = 'PLATFORM' THEN 'PLATFORM' ELSE shop_id END");
            $table->unique(['issuer_key', 'code']);
        });
        Schema::table('coupons', fn (Blueprint $table) => $table->dropUnique(['code']));
    }

    public function down(): void
    {
        // Restore the former constraint first so conflicting codes cannot silently be lost.
        Schema::table('coupons', fn (Blueprint $table) => $table->unique('code'));
        Schema::table('coupons', function (Blueprint $table) {
            $table->dropUnique(['issuer_key', 'code']);
            $table->dropColumn('issuer_key');
        });
    }
};
