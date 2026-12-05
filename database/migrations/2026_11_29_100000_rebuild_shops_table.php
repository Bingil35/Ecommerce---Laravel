<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * Xây lại bảng shops theo "Danh sách bảng" (SCRUM-106 / SCRUM-107).
 *
 * Migration phân quyền tạo tạm bảng shops tối giản (id số, cột name). Tài liệu dùng UUID cho mọi bảng
 * nghiệp vụ và các bảng sau (products, suborders, coupons, subcarts, conversations...) đều có
 * shop_id CHAR(36) trỏ vào shops.id.
 *
 * Dữ liệu cũ được giữ lại: mỗi cửa hàng cũ được chép sang bảng mới (id UUID mới, name → shop_name,
 * slug sinh từ tên, trạng thái PENDING để admin xét duyệt, giữ nguyên thời điểm tạo/cập nhật).
 * Bảng cũ chỉ bị xóa sau khi số bản ghi và danh sách chủ shop ở bảng mới khớp với bảng cũ.
 *
 * Khác tài liệu có chủ ý: owner_user_id, shop_name và slug là NOT NULL vì cửa hàng nào cũng phải có
 * chủ, tên và đường dẫn công khai.
 */
return new class extends Migration
{
    private const NEW_TABLE = 'shops_rebuilt';

    private const SLUG_MAX_LENGTH = 255;

    /**
     * Run the migrations.
     */
    public function up(): void
    {
        $legacyShops = DB::table('shops')->orderBy('id')->get(['id', 'owner_user_id', 'name', 'created_at', 'updated_at']);

        $duplicateOwners = $legacyShops->countBy('owner_user_id')->filter(fn (int $count) => $count > 1)->keys();

        if ($duplicateOwners->isNotEmpty()) {
            throw new RuntimeException(
                'Không thể chuyển bảng shops: mỗi tài khoản chỉ được sở hữu một cửa hàng, nhưng các owner_user_id sau đang có nhiều cửa hàng: '
                .$duplicateOwners->implode(', ').'. Hãy xử lý các cửa hàng trùng rồi chạy lại migration. Bảng shops chưa bị thay đổi.'
            );
        }

        Schema::dropIfExists(self::NEW_TABLE);

        Schema::create(self::NEW_TABLE, function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignId('owner_user_id');
            $table->string('shop_name');
            $table->string('slug');
            $table->text('logo_url')->nullable();
            $table->text('banner_url')->nullable();
            $table->string('phone')->nullable();
            $table->string('email')->nullable();
            $table->text('address')->nullable();
            $table->string('address_province')->nullable();
            $table->string('address_ward')->nullable();
            $table->text('address_detail')->nullable();
            $table->decimal('rating_average', 18, 2)->default(0);
            $table->integer('rating_count')->default(0);
            $table->integer('followers_count')->default(0);
            $table->string('status', 30)->default('PENDING');
            $table->timestamps();

            // Đặt sẵn tên index theo bảng shops để sau khi đổi tên bảng vẫn đúng quy ước của Laravel.
            $table->unique('owner_user_id', 'shops_owner_user_id_unique');
            $table->unique('slug', 'shops_slug_unique');
            $table->index('status', 'shops_status_index');
        });

        $usedSlugs = [];
        $rows = $legacyShops->map(function (object $shop) use (&$usedSlugs): array {
            $slug = $this->uniqueSlug((string) $shop->name, $usedSlugs);
            $usedSlugs[$slug] = true;

            return [
                'id' => (string) Str::uuid7(),
                'owner_user_id' => $shop->owner_user_id,
                'shop_name' => $shop->name,
                'slug' => $slug,
                'status' => 'PENDING',
                'created_at' => $shop->created_at,
                'updated_at' => $shop->updated_at,
            ];
        });

        foreach ($rows->chunk(500) as $chunk) {
            DB::table(self::NEW_TABLE)->insert($chunk->values()->all());
        }

        $expectedOwners = $legacyShops->pluck('owner_user_id')->map(fn ($id) => (int) $id)->sort()->values()->all();
        $copiedOwners = DB::table(self::NEW_TABLE)->pluck('owner_user_id')->map(fn ($id) => (int) $id)->sort()->values()->all();

        if ($copiedOwners !== $expectedOwners) {
            Schema::drop(self::NEW_TABLE);

            throw new RuntimeException('Dữ liệu chép sang bảng shops mới không khớp với bảng cũ. Bảng shops cũ được giữ nguyên.');
        }

        Schema::drop('shops');
        Schema::rename(self::NEW_TABLE, 'shops');

        // Thêm khóa ngoại sau khi bảng cũ đã bị xóa để tên shops_owner_user_id_foreign không bị trùng.
        Schema::table('shops', function (Blueprint $table) {
            $table->foreign('owner_user_id')->references('id')->on('users')->cascadeOnDelete();
        });
    }

    /**
     * Reverse the migrations: trả lại bảng shops tối giản như migration phân quyền đã tạo.
     *
     * Bảng cũ không có chỗ chứa slug, liên hệ, địa chỉ, ảnh và trạng thái, nên khi bảng đang có dữ liệu
     * thì rollback dừng lại thay vì âm thầm làm mất dữ liệu.
     */
    public function down(): void
    {
        $count = DB::table('shops')->count();

        if ($count > 0) {
            throw new RuntimeException(
                "Không thể rollback: bảng shops đang có {$count} cửa hàng và bảng cũ không chứa được slug, liên hệ, địa chỉ, ảnh, trạng thái. "
                .'Hãy sao lưu và xử lý dữ liệu trước (trên máy phát triển có thể dùng php artisan migrate:fresh).'
            );
        }

        Schema::drop('shops');

        Schema::create('shops', function (Blueprint $table) {
            $table->id();
            $table->foreignId('owner_user_id')->constrained('users')->cascadeOnDelete();
            $table->string('name');
            $table->timestamps();
        });
    }

    /**
     * Slug không trùng (trong các slug đã dùng), tối đa 255 ký tự kể cả hậu tố "-2", "-3"...
     *
     * @param  array<string, true>  $usedSlugs
     */
    private function uniqueSlug(string $name, array $usedSlugs): string
    {
        $base = Str::slug($name);
        $base = $base === '' ? 'shop' : $base;

        $slug = rtrim(substr($base, 0, self::SLUG_MAX_LENGTH), '-');
        $suffix = 2;

        while (isset($usedSlugs[$slug])) {
            $ending = '-'.$suffix++;
            $slug = rtrim(substr($base, 0, self::SLUG_MAX_LENGTH - strlen($ending)), '-').$ending;
        }

        return $slug;
    }
};
