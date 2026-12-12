<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('products', function (Blueprint $table) {
            // Live rows share the empty namespace; archived rows use their own ID.
            $table->char('archive_key', 36)->default('');
            $table->unique(['slug', 'archive_key']);
            $table->dropUnique(['slug']);
        });

        Schema::table('product_variants', function (Blueprint $table) {
            $table->char('archive_key', 36)->default('');
            $table->unique(['product_id', 'sku', 'archive_key']);
            $table->unique(['product_id', 'combination_key', 'archive_key'], 'variants_combination_archive_unique');
            $table->dropUnique(['product_id', 'sku']);
            $table->dropUnique(['product_id', 'combination_key']);
        });
    }

    public function down(): void
    {
        Schema::table('products', function (Blueprint $table) {
            $table->unique('slug');
            $table->dropUnique(['slug', 'archive_key']);
            $table->dropColumn('archive_key');
        });

        Schema::table('product_variants', function (Blueprint $table) {
            $table->unique(['product_id', 'sku']);
            $table->unique(['product_id', 'combination_key']);
            $table->dropUnique(['product_id', 'sku', 'archive_key']);
            $table->dropUnique('variants_combination_archive_unique');
            $table->dropColumn('archive_key');
        });
    }
};
