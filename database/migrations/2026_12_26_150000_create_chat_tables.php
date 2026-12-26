<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('conversations', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignId('customer_id')->constrained('users')->cascadeOnDelete();
            $table->foreignUuid('shop_id')->constrained('shops')->cascadeOnDelete();
            $table->timestamp('created_at');
            $table->timestamp('last_message_at')->nullable();
            $table->unique(['customer_id', 'shop_id']);
            $table->index(['shop_id', 'last_message_at']);
        });
        Schema::create('messages', function (Blueprint $table) {
            $table->id('sequence');
            $table->uuid('id')->unique();
            $table->foreignUuid('conversation_id')->constrained('conversations')->cascadeOnDelete();
            $table->foreignId('sender_id')->nullable()->constrained('users')->nullOnDelete();
            $table->uuid('client_id')->nullable();
            $table->string('message_type', 30);
            $table->text('content');
            $table->boolean('is_read')->default(false);
            $table->timestamp('created_at');
            $table->index(['conversation_id', 'sequence']);
            $table->index(['conversation_id', 'is_read', 'sender_id']);
            $table->unique(['conversation_id', 'sender_id', 'client_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('messages');
        Schema::dropIfExists('conversations');
    }
};
