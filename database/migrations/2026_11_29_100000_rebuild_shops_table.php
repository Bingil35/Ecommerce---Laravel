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
 * Cách thay bảng an toàn (MySQL không rollback được DDL theo nhóm):
 *  1. Tạo bảng thay thế shops_rebuilt với đầy đủ cột, index, unique và khóa ngoại.
 *  2. Chép dữ liệu cũ sang (id UUID mới, name → shop_name, slug từ tên, trạng thái PENDING,
 *     giữ timestamps) rồi đối chiếu số bản ghi và danh sách chủ shop.
 *  3. Hoán đổi tên trong MỘT lệnh: shops → shops_legacy, shops_rebuilt → shops. Không có lúc nào
 *     ứng dụng thiếu bảng shops.
 *  4. Đối chiếu lại bảng shops mới với shops_legacy; chỉ khi đủ mọi cửa hàng cũ mới xóa shops_legacy.
 *     Thiếu thì hoán đổi ngược lại để ứng dụng dùng lại bảng cũ.
 *
 * Rollback đi theo đúng cách đó ở chiều ngược lại và chỉ chạy khi bảng không có cửa hàng nào.
 *
 * Nếu lần chạy trước dừng giữa chừng, chạy lại migration (hoặc rollback) sẽ tiếp tục từ đúng bước còn dở.
 *
 * Khác tài liệu có chủ ý: owner_user_id, shop_name và slug là NOT NULL vì cửa hàng nào cũng phải có
 * chủ, tên và đường dẫn công khai.
 */
return new class extends Migration
{
    private const NEW_TABLE = 'shops_rebuilt';

    private const LEGACY_TABLE = 'shops_legacy';

    /** Bảng tối giản được dựng sẵn khi rollback, trước khi hoán đổi. */
    private const ROLLBACK_TABLE = 'shops_rollback';

    /** Bảng shops (đang trống) bị thay ra khi rollback, chờ kiểm tra lại rồi mới xóa. */
    private const DISCARDED_TABLE = 'shops_discarded';

    private const FOREIGN_KEY = 'shops_owner_user_id_foreign';

    /** Tên khóa ngoại tạm của bảng thay thế trên MySQL (tên khóa ngoại phải duy nhất trong cả database). */
    private const TEMPORARY_FOREIGN_KEY = 'shops_rebuilt_owner_user_id_foreign';

    private const SLUG_MAX_LENGTH = 255;

    /**
     * Run the migrations.
     */
    public function up(): void
    {
        if (Schema::hasColumn('shops', 'shop_name')) {
            // Lần chạy trước đã hoán đổi bảng nhưng chưa dọn xong.
            $this->finishAfterSwap();

            return;
        }

        if (Schema::hasTable(self::LEGACY_TABLE)) {
            throw new RuntimeException(
                'Không thể chuyển bảng shops: đã có bảng '.self::LEGACY_TABLE.' từ trước. '
                .'Hãy kiểm tra và xử lý bảng này thủ công rồi chạy lại migration. Bảng shops chưa bị thay đổi.'
            );
        }

        $legacyShops = DB::table('shops')->orderBy('id')->get(['id', 'owner_user_id', 'name', 'created_at', 'updated_at']);

        $duplicateOwners = $legacyShops->countBy('owner_user_id')->filter(fn (int $count) => $count > 1)->keys();

        if ($duplicateOwners->isNotEmpty()) {
            throw new RuntimeException(
                'Không thể chuyển bảng shops: mỗi tài khoản chỉ được sở hữu một cửa hàng, nhưng các owner_user_id sau đang có nhiều cửa hàng: '
                .$duplicateOwners->implode(', ').'. Hãy xử lý các cửa hàng trùng rồi chạy lại migration. Bảng shops chưa bị thay đổi.'
            );
        }

        // Bảng thay thế còn sót từ lần chạy lỗi trước (chưa từng được hoán đổi, ứng dụng chưa dùng) thì tạo lại.
        Schema::dropIfExists(self::NEW_TABLE);
        $this->createReplacementTable();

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

        if ($this->ownersOf(self::NEW_TABLE) !== $this->ownersOf('shops')) {
            Schema::drop(self::NEW_TABLE);

            throw new RuntimeException('Dữ liệu chép sang bảng shops mới không khớp với bảng cũ. Bảng shops cũ được giữ nguyên.');
        }

        $this->renameTablesAtomically(['shops' => self::LEGACY_TABLE, self::NEW_TABLE => 'shops']);

        $this->finishAfterSwap();
    }

    /**
     * Reverse the migrations: trả lại bảng shops tối giản như migration phân quyền đã tạo.
     *
     * Bảng cũ không có chỗ chứa slug, liên hệ, địa chỉ, ảnh và trạng thái, nên khi bảng đang có dữ liệu
     * thì rollback dừng lại thay vì âm thầm làm mất dữ liệu.
     *
     * Bảng tối giản được dựng xong trước rồi mới hoán đổi tên trong một lệnh, nên dừng ở bất kỳ bước nào
     * thì bảng shops vẫn tồn tại và chạy lại rollback sẽ làm nốt phần còn dở.
     */
    public function down(): void
    {
        if (Schema::hasColumn('shops', 'shop_name')) {
            $this->ensureNoShopsToLose(DB::table('shops')->count());

            // Bảng tối giản còn sót từ lần rollback lỗi trước (chưa được hoán đổi) thì tạo lại.
            Schema::dropIfExists(self::ROLLBACK_TABLE);
            $this->createMinimalTable();

            $this->renameTablesAtomically(['shops' => self::DISCARDED_TABLE, self::ROLLBACK_TABLE => 'shops']);
        }

        $this->finishRollbackAfterSwap();
    }

    /**
     * Kiểm tra lại bảng vừa bị thay ra, chỉ xóa khi nó thật sự trống, rồi đặt tên khóa ngoại chuẩn.
     */
    private function finishRollbackAfterSwap(): void
    {
        if (Schema::hasTable(self::DISCARDED_TABLE)) {
            $count = DB::table(self::DISCARDED_TABLE)->count();

            if ($count > 0) {
                // Có cửa hàng được đăng ký ngay trước lúc hoán đổi: trả bảng đó về cho ứng dụng.
                $this->renameTablesAtomically(['shops' => self::ROLLBACK_TABLE, self::DISCARDED_TABLE => 'shops']);
                $this->ensureNoShopsToLose($count);
            }

            Schema::drop(self::DISCARDED_TABLE);
        }

        $this->useStandardForeignKeyName();
    }

    private function ensureNoShopsToLose(int $count): void
    {
        if ($count > 0) {
            throw new RuntimeException(
                "Không thể rollback: bảng shops đang có {$count} cửa hàng và bảng cũ không chứa được slug, liên hệ, địa chỉ, ảnh, trạng thái. "
                .'Hãy sao lưu và xử lý dữ liệu trước (trên máy phát triển có thể dùng php artisan migrate:fresh).'
            );
        }
    }

    /**
     * Bảng shops đúng như migration phân quyền đã tạo, dưới tên tạm.
     */
    private function createMinimalTable(): void
    {
        Schema::create(self::ROLLBACK_TABLE, function (Blueprint $table) {
            $table->id();
            $table->foreignId('owner_user_id');
            $table->string('name');
            $table->timestamps();

            if ($this->isMysql()) {
                // MySQL tự tạo index cùng tên với khóa ngoại; đặt sẵn tên chuẩn vì khóa ngoại đang mang tên tạm.
                $table->index('owner_user_id', self::FOREIGN_KEY);
            }

            $table->foreign('owner_user_id', $this->replacementForeignKeyName())->references('id')->on('users')->cascadeOnDelete();
        });
    }

    /**
     * Bước 4: đối chiếu bảng mới với bảng cũ đã đổi tên, xóa bảng cũ khi khớp, rồi đặt tên khóa ngoại chuẩn.
     */
    private function finishAfterSwap(): void
    {
        if (Schema::hasTable(self::LEGACY_TABLE)) {
            // Chỉ xét cửa hàng cũ bị thiếu: bảng mới có thể có thêm cửa hàng đăng ký sau khi hoán đổi.
            if (array_diff($this->ownersOf(self::LEGACY_TABLE), $this->ownersOf('shops')) !== []) {
                // Bảng mới thiếu cửa hàng so với bảng cũ: trả bảng cũ về cho ứng dụng.
                $this->renameTablesAtomically(['shops' => self::NEW_TABLE, self::LEGACY_TABLE => 'shops']);

                throw new RuntimeException(
                    'Bảng shops mới không khớp với bảng cũ sau khi hoán đổi. Đã trả lại bảng shops cũ; '
                    .'bảng mới được giữ ở '.self::NEW_TABLE.' để kiểm tra.'
                );
            }

            Schema::drop(self::LEGACY_TABLE);
        }

        $this->useStandardForeignKeyName();
    }

    private function createReplacementTable(): void
    {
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

            // Tên index đặt sẵn theo bảng shops để sau khi hoán đổi vẫn đúng quy ước của Laravel.
            $table->unique('owner_user_id', 'shops_owner_user_id_unique');
            $table->unique('slug', 'shops_slug_unique');
            $table->index('status', 'shops_status_index');
            $table->foreign('owner_user_id', $this->replacementForeignKeyName())->references('id')->on('users')->cascadeOnDelete();
        });
    }

    private function replacementForeignKeyName(): string
    {
        return $this->isMysql() ? self::TEMPORARY_FOREIGN_KEY : self::FOREIGN_KEY;
    }

    /**
     * Trên MySQL, khóa ngoại của bảng thay thế mang tên tạm vì bảng cũ còn giữ tên chuẩn.
     * Sau khi bảng cũ bị xóa: thêm khóa ngoại tên chuẩn trước, rồi mới bỏ khóa ngoại tạm,
     * để không có lúc nào bảng shops thiếu khóa ngoại.
     */
    private function useStandardForeignKeyName(): void
    {
        if (! $this->isMysql()) {
            return;
        }

        $names = array_column(Schema::getForeignKeys('shops'), 'name');

        if (! in_array(self::FOREIGN_KEY, $names, true)) {
            Schema::table('shops', function (Blueprint $table) {
                $table->foreign('owner_user_id', self::FOREIGN_KEY)->references('id')->on('users')->cascadeOnDelete();
            });
        }

        if (in_array(self::TEMPORARY_FOREIGN_KEY, $names, true)) {
            Schema::table('shops', function (Blueprint $table) {
                $table->dropForeign(self::TEMPORARY_FOREIGN_KEY);
            });
        }
    }

    /**
     * Đổi tên nhiều bảng cùng lúc: MySQL dùng một lệnh RENAME TABLE (nguyên tử);
     * các database hỗ trợ DDL trong transaction (SQLite, PostgreSQL) đổi tên trong một transaction.
     *
     * @param  array<string, string>  $renames  tên cũ => tên mới, theo thứ tự thực hiện
     */
    private function renameTablesAtomically(array $renames): void
    {
        if ($this->isMysql()) {
            $prefix = DB::getTablePrefix();
            $clauses = [];

            foreach ($renames as $from => $to) {
                $clauses[] = "`{$prefix}{$from}` TO `{$prefix}{$to}`";
            }

            DB::statement('RENAME TABLE '.implode(', ', $clauses));

            return;
        }

        DB::transaction(function () use ($renames) {
            foreach ($renames as $from => $to) {
                Schema::rename($from, $to);
            }
        });
    }

    /**
     * Danh sách owner_user_id (đã sắp xếp) của một bảng, dùng để đối chiếu hai bảng.
     *
     * @return list<int>
     */
    private function ownersOf(string $table): array
    {
        $owners = DB::table($table)->pluck('owner_user_id')->map(fn ($id) => (int) $id)->all();
        sort($owners);

        return $owners;
    }

    private function isMysql(): bool
    {
        return in_array(DB::getDriverName(), ['mysql', 'mariadb'], true);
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
