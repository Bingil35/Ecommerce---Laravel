<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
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
        DB::transaction(function () {
            $this->releaseArchivedKey('products', 'slug', 255);
            $this->releaseArchivedKey('product_variants', 'sku', 255, 'product_id');
            $this->releaseArchivedKey('product_variants', 'combination_key', 64, 'product_id');
        });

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

    private function releaseArchivedKey(string $table, string $key, int $length, ?string $scope = null): void
    {
        $duplicates = DB::table("$table as other")
            ->whereColumn("other.$key", "archived.$key")
            ->whereColumn('other.id', '<>', 'archived.id');
        if ($scope !== null) {
            $duplicates->whereColumn("other.$scope", "archived.$scope");
        }

        // Only rename conflicting archived keys. Keep live keys and all row IDs intact.
        $archived = DB::table("$table as archived")->where('archive_key', '<>', '')
            ->whereExists($duplicates)->lazyById(500, 'archived.id', 'id');
        foreach ($archived as $row) {
            $used = DB::table($table)->where('id', '<>', $row->id);
            if ($scope !== null) {
                $used->where($scope, $row->{$scope});
            }

            $suffix = '#'.$row->id;
            $attempt = 0;
            do {
                $marker = $attempt === 0 ? $suffix : $suffix.'-'.$attempt;
                $replacement = mb_substr($row->{$key}, 0, $length - strlen($marker)).$marker;
                $attempt++;
            } while ((clone $used)->where($key, $replacement)->exists());

            DB::table($table)->where('id', $row->id)->update([$key => $replacement]);
        }
    }
};
