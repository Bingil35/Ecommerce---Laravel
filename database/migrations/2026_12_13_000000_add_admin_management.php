<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('shops', fn (Blueprint $table) => $table->text('review_note')->nullable());
        Schema::create('notifications', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('reference_type', 30)->default('SYSTEM');
            $table->boolean('is_read')->default(false);
            $table->foreignId('user_id')->nullable()->constrained()->cascadeOnDelete();
            $table->string('title')->nullable();
            $table->text('content')->nullable();
            $table->uuid('reference_id')->nullable();
            $table->timestamp('created_at')->nullable();
            $table->index(['user_id', 'is_read', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('notifications');
        Schema::table('shops', fn (Blueprint $table) => $table->dropColumn('review_note'));
    }
};
