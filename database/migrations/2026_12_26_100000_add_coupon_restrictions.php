<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->boolean('coupon_restricted')->default(false)->index();
            $table->timestamp('coupon_restricted_at')->nullable();
            $table->text('coupon_restriction_reason')->nullable();
            $table->timestamp('coupon_restriction_reviewed_at')->nullable();
            $table->unsignedBigInteger('coupon_restriction_reviewed_by')->nullable();
        });
        Schema::create('coupon_restriction_audits', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('user_id')->index();
            $table->text('reason')->nullable();
            $table->timestamp('restricted_at')->nullable();
            $table->unsignedBigInteger('reviewed_by');
            $table->timestamp('reviewed_at');
        });
        Schema::create('platform_coupon_audits', function (Blueprint $table) {
            $table->id();
            $table->uuid('coupon_id');
            $table->unsignedBigInteger('admin_id');
            $table->unsignedInteger('revision');
            $table->json('snapshot');
            $table->timestamp('created_at');
            $table->unique(['coupon_id', 'revision']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('platform_coupon_audits');
        Schema::dropIfExists('coupon_restriction_audits');
        Schema::table('users', function (Blueprint $table) {
            $table->dropIndex(['coupon_restricted']);
            $table->dropColumn(['coupon_restricted', 'coupon_restricted_at', 'coupon_restriction_reason', 'coupon_restriction_reviewed_at', 'coupon_restriction_reviewed_by']);
        });
    }
};
