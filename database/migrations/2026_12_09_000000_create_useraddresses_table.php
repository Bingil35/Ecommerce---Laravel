<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('useraddresses', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->boolean('is_default')->default(false);
            $table->foreignId('user_id')->nullable()->constrained()->cascadeOnDelete();
            $table->string('recipient_name')->nullable();
            $table->string('recipient_phone')->nullable();
            $table->string('province_city')->nullable();
            $table->string('province_code')->nullable();
            $table->string('ward')->nullable();
            $table->string('ward_code')->nullable();
            $table->text('address_detail')->nullable();
            $table->timestamps();
            $table->index(['user_id', 'is_default', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('useraddresses');
    }
};
