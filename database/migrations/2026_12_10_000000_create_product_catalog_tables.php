<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('categories', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('parent_id')->nullable()->constrained('categories')->restrictOnDelete();
            $table->string('name');
            $table->string('slug')->unique();
            $table->string('status', 30)->default('ACTIVE');
            $table->text('image_url')->nullable();
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->timestamps();
        });

        Schema::create('products', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('shop_id')->constrained()->restrictOnDelete();
            $table->foreignUuid('category_id')->nullable()->constrained()->restrictOnDelete();
            $table->string('name');
            $table->string('slug')->unique();
            $table->text('description')->nullable();
            $table->string('status', 30)->default('DRAFT');
            $table->timestamps();
        });

        Schema::create('product_variants', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('product_id')->constrained()->cascadeOnDelete();
            $table->string('sku');
            $table->decimal('price', 14, 2);
            $table->char('combination_key', 64);
            $table->string('status', 30)->default('ACTIVE');
            $table->timestamps();
            $table->unique(['product_id', 'sku']);
            $table->unique(['product_id', 'combination_key']);
        });

        $optionCollation = in_array(Schema::getConnection()->getDriverName(), ['mysql', 'mariadb'], true) ? 'utf8mb4_bin' : null;

        Schema::create('product_options', function (Blueprint $table) use ($optionCollation) {
            $table->uuid('id')->primary();
            $table->foreignUuid('product_id')->constrained()->cascadeOnDelete();
            $table->string('name', 80)->collation($optionCollation);
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->unique(['product_id', 'name']);
        });

        Schema::create('product_option_values', function (Blueprint $table) use ($optionCollation) {
            $table->uuid('id')->primary();
            $table->foreignUuid('product_option_id')->constrained()->cascadeOnDelete();
            $table->string('value', 80)->collation($optionCollation);
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->unique(['product_option_id', 'value']);
        });

        Schema::create('variant_option_values', function (Blueprint $table) {
            $table->foreignUuid('variant_id')->constrained('product_variants')->cascadeOnDelete();
            $table->foreignUuid('option_value_id')->constrained('product_option_values')->cascadeOnDelete();
            $table->primary(['variant_id', 'option_value_id']);
        });

        Schema::create('inventories', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('variant_id')->unique()->constrained('product_variants')->cascadeOnDelete();
            $table->unsignedInteger('quantity')->default(0);
            $table->unsignedInteger('reserved_quantity')->default(0);
            $table->unsignedInteger('sold_quantity')->default(0);
            $table->unsignedInteger('low_stock_threshold')->nullable();
            $table->timestamp('updated_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('inventories');
        Schema::dropIfExists('variant_option_values');
        Schema::dropIfExists('product_option_values');
        Schema::dropIfExists('product_options');
        Schema::dropIfExists('product_variants');
        Schema::dropIfExists('products');
        Schema::dropIfExists('categories');
    }
};
