<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('kala_daily_check_ins', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->date('claim_date');
            $table->unsignedTinyInteger('day');
            $table->unsignedInteger('points');
            $table->dateTime('created_at');
            $table->unique(['user_id', 'claim_date']);
            $table->uuid('transaction_id')->unique();
            $table->foreign('transaction_id')->references('id')->on('kala_transactions')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('kala_daily_check_ins');
    }
};
