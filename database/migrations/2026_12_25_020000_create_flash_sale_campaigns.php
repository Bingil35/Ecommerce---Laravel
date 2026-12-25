<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('flash_campaigns', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('shop_id')->constrained()->restrictOnDelete();
            $table->string('name', 150);
            $table->dateTime('start_at');
            $table->dateTime('end_at');
            $table->dateTime('ended_at')->nullable();
            $table->string('approval_status', 20)->default('DRAFT');
            $table->string('state', 20)->default('DRAFT');
            $table->text('review_note')->nullable();
            $table->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->dateTime('approved_at')->nullable();
            $table->unsignedInteger('revision')->default(1);
            $table->timestamps();
            $table->index(['approval_status', 'start_at', 'end_at']);
            $table->index(['shop_id', 'created_at']);
        });
        Schema::create('flash_offers', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('campaign_id')->constrained('flash_campaigns')->restrictOnDelete();
            $table->foreignUuid('variant_id')->constrained('product_variants')->restrictOnDelete();
            $table->decimal('sale_price', 14, 2);
            $table->unsignedInteger('quota');
            $table->unsignedInteger('per_customer_limit');
            $table->unsignedInteger('allocated_quantity')->default(0);
            $table->unique(['campaign_id', 'variant_id']);
            $table->index('variant_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('flash_offers');
        Schema::dropIfExists('flash_campaigns');
    }
};
