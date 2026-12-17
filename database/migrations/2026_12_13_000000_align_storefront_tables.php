<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('brands', fn (Blueprint $table) => $table->renameColumn('image_url', 'logo_url'));

        Schema::table('banners', fn (Blueprint $table) => $table->dropIndex(['status', 'sort_order']));
        Schema::rename('banners', 'systembanners');
        Schema::table('systembanners', function (Blueprint $table) {
            $table->renameColumn('name', 'title');
            $table->renameColumn('sort_order', 'priority');
        });
        Schema::table('systembanners', function (Blueprint $table) {
            $table->string('title')->nullable()->change();
            $table->text('image_url')->nullable()->change();
            $table->integer('priority')->default(0)->change();
            $table->index(['status', 'priority']);
        });

        Schema::table('product_variants', function (Blueprint $table) {
            $table->renameColumn('compare_at_price', 'compare_price');
        });
        Schema::table('product_variants', function (Blueprint $table) {
            $table->decimal('cost_price', 18, 2)->nullable();
            $table->foreignUuid('primary_media_id')->nullable()->constrained('product_media')->nullOnDelete();
        });

        Schema::table('product_media', function (Blueprint $table) {
            $table->renameColumn('type', 'media_type');
        });
        Schema::table('product_media', fn (Blueprint $table) => $table->timestamp('created_at')->nullable());

        Schema::table('products', function (Blueprint $table) {
            $table->boolean('is_featured')->default(false);
            $table->decimal('rating_average', 18, 2)->default(0);
            $table->integer('rating_count')->default(0);
            $table->text('thumbnail_url')->nullable();
        });
        DB::table('product_media')->where('is_cover', true)->where('media_type', 'image')
            ->orderBy('id')->each(fn ($media) => DB::table('products')->where('id', $media->product_id)
            ->update(['thumbnail_url' => '/product-media/'.$media->id]));

        $this->rebuildTagMappings('product_tag_id', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('product_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('tag_id')->constrained('product_tags')->cascadeOnDelete();
            $table->unique(['product_id', 'tag_id']);
            $table->index('tag_id');
        }, fn ($row) => ['id' => (string) Str::uuid(), 'product_id' => $row->product_id, 'tag_id' => $row->product_tag_id]);
    }

    public function down(): void
    {
        $this->rebuildTagMappings('tag_id', function (Blueprint $table) {
            $table->foreignUuid('product_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('product_tag_id')->constrained()->cascadeOnDelete();
            $table->primary(['product_id', 'product_tag_id']);
            $table->index('product_tag_id');
        }, fn ($row) => ['product_id' => $row->product_id, 'product_tag_id' => $row->tag_id]);

        Schema::table('products', function (Blueprint $table) {
            $table->dropColumn(['is_featured', 'rating_average', 'rating_count', 'thumbnail_url']);
        });

        Schema::table('product_media', fn (Blueprint $table) => $table->dropColumn('created_at'));
        Schema::table('product_media', function (Blueprint $table) {
            $table->renameColumn('media_type', 'type');
        });

        Schema::table('product_variants', function (Blueprint $table) {
            $table->dropConstrainedForeignId('primary_media_id');
            $table->dropColumn('cost_price');
        });
        Schema::table('product_variants', function (Blueprint $table) {
            $table->renameColumn('compare_price', 'compare_at_price');
        });

        // Cột cũ không nhận NULL và chỉ chứa số không âm nhỏ.
        DB::table('systembanners')->whereNull('title')->update(['title' => '']);
        DB::table('systembanners')->whereNull('image_url')->update(['image_url' => '']);
        DB::table('systembanners')->where('priority', '<', 0)->update(['priority' => 0]);
        DB::table('systembanners')->where('priority', '>', 65535)->update(['priority' => 65535]);
        Schema::table('systembanners', fn (Blueprint $table) => $table->dropIndex(['status', 'priority']));
        Schema::table('systembanners', function (Blueprint $table) {
            $table->string('title')->nullable(false)->change();
            $table->text('image_url')->nullable(false)->change();
            $table->unsignedSmallInteger('priority')->default(0)->change();
        });
        Schema::table('systembanners', function (Blueprint $table) {
            $table->renameColumn('title', 'name');
            $table->renameColumn('priority', 'sort_order');
        });
        Schema::rename('systembanners', 'banners');
        Schema::table('banners', fn (Blueprint $table) => $table->index(['status', 'sort_order']));

        Schema::table('brands', fn (Blueprint $table) => $table->renameColumn('logo_url', 'image_url'));
    }

    /**
     * Đổi bảng cũ sang tên tạm, tạo bảng mới rồi chép dữ liệu, để lỗi giữa chừng không làm mất liên kết.
     */
    private function rebuildTagMappings(string $tagColumn, Closure $schema, Closure $copy): void
    {
        Schema::table('product_tag_mappings', function (Blueprint $table) use ($tagColumn) {
            $table->dropForeign(['product_id']);
            $table->dropForeign([$tagColumn]);
        });
        Schema::rename('product_tag_mappings', 'product_tag_mappings_old');
        Schema::create('product_tag_mappings', $schema);

        DB::table('product_tag_mappings_old')->orderBy('product_id')->orderBy($tagColumn)
            ->chunk(500, fn ($rows) => DB::table('product_tag_mappings')->insert($rows->map($copy)->all()));

        Schema::drop('product_tag_mappings_old');
    }
};
