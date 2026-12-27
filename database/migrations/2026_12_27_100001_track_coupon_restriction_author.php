<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', fn (Blueprint $table) => $table->unsignedBigInteger('coupon_restricted_by')->nullable());
        Schema::table('coupon_restriction_audits', fn (Blueprint $table) => $table->unsignedBigInteger('restricted_by')->nullable());
    }

    public function down(): void
    {
        Schema::table('coupon_restriction_audits', fn (Blueprint $table) => $table->dropColumn('restricted_by'));
        Schema::table('users', fn (Blueprint $table) => $table->dropColumn('coupon_restricted_by'));
    }
};
