<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        foreach (['brands', 'banners', 'product_tags'] as $name) {
            Schema::create($name, function (Blueprint $table) use ($name) {
                $table->uuid('id')->primary();
                $table->string('name');
                if ($name !== 'banners') {
                    $table->string('slug')->unique();
                }
                if ($name !== 'product_tags') {
                    $table->text('image_url')->nullable($name !== 'banners');
                }
                $table->string('status', 30)->default('ACTIVE');
                $table->unsignedSmallInteger('sort_order')->default(0);
                $table->timestamps();
                $table->index(['status', 'sort_order']);
            });
        }

        Schema::table('products', function (Blueprint $table) {
            $table->foreignUuid('brand_id')->nullable()->constrained()->restrictOnDelete();
        });

        Schema::create('product_tag_mappings', function (Blueprint $table) {
            $table->foreignUuid('product_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('product_tag_id')->constrained()->cascadeOnDelete();
            $table->primary(['product_id', 'product_tag_id']);
            $table->index('product_tag_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('product_tag_mappings');
        Schema::table('products', function (Blueprint $table) {
            $table->dropConstrainedForeignId('brand_id');
        });
        Schema::dropIfExists('product_tags');
        Schema::dropIfExists('banners');
        Schema::dropIfExists('brands');
    }
};
