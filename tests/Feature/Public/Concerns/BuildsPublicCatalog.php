<?php

namespace Tests\Feature\Public\Concerns;

use App\Models\Shop;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;

/**
 * Dựng dữ liệu catalog công khai cho test API /api/public/*.
 *
 * Các bảng catalog (categories, brands, systembanners, products, ...) chưa có Eloquent model nên
 * không dùng được factory của Laravel; helper này chèn thẳng bản ghi với khóa chính UUID (CHAR(36))
 * theo docs/database/Danh_sach_bang.md.
 */
trait BuildsPublicCatalog
{
    /** Đồng hồ giả để created_at của sản phẩm tăng dần: tạo sau thì mới hơn. */
    private int $catalogClock = 0;

    /**
     * Laravel tự gọi khi setUp (setUp + tên trait). Tắt debug để lỗi JSON có đúng dạng như trên
     * production ({message} hoặc {message, errors}), không kèm exception/trace từ APP_DEBUG của .env.
     */
    protected function setUpBuildsPublicCatalog(): void
    {
        config(['app.debug' => false]);
    }

    /**
     * Chạy $callback mà không kiểm tra khóa ngoại, để giả lập dữ liệu hỏng.
     * SQLite bỏ qua PRAGMA foreign_keys trong transaction của RefreshDatabase, nên dùng defer_foreign_keys:
     * ràng buộc chỉ được kiểm khi commit, mà transaction của test luôn rollback.
     */
    protected function withBrokenForeignKeys(callable $callback): mixed
    {
        if (DB::getDriverName() === 'sqlite') {
            DB::statement('PRAGMA defer_foreign_keys = ON');

            return $callback();
        }

        return Schema::withoutForeignKeyConstraints($callback);
    }

    /** @param array<string, mixed> $data */
    protected function insertRow(string $table, array $data): string
    {
        $id = (string) Str::uuid();
        DB::table($table)->insert(['id' => $id, ...$data]);

        return $id;
    }

    /** @param array<string, mixed> $attributes */
    protected function openShop(array $attributes = []): Shop
    {
        return Shop::factory()->active()->create($attributes);
    }

    protected function category(string $slug, ?string $parent = null, string $status = 'ACTIVE', int $sort = 0, ?string $name = null): string
    {
        return $this->insertRow('categories', [
            'name' => $name ?? Str::headline($slug), 'slug' => $slug, 'parent_id' => $parent,
            'status' => $status, 'sort_order' => $sort,
        ]);
    }

    protected function brand(string $slug, string $status = 'ACTIVE', int $sort = 0, ?string $name = null): string
    {
        return $this->insertRow('brands', [
            'name' => $name ?? Str::headline($slug), 'slug' => $slug, 'status' => $status,
            'sort_order' => $sort, 'logo_url' => "/logo/$slug.png",
        ]);
    }

    protected function banner(?string $title, int $priority = 0, string $status = 'ACTIVE', ?string $image = '/banner.png'): string
    {
        return $this->insertRow('systembanners', [
            'title' => $title, 'priority' => $priority, 'status' => $status, 'image_url' => $image,
        ]);
    }

    /**
     * Sản phẩm ACTIVE, mặc định có một biến thể ACTIVE giá 100.
     *
     * @param  array<string, mixed>  $data  cột của products, ghi đè mặc định
     * @param  list<array<string, mixed>>  $variants  cột của product_variants cho từng biến thể
     */
    protected function product(Shop $shop, string $slug, array $data = [], array $variants = [['price' => 100]]): string
    {
        $id = $this->insertRow('products', [
            'name' => Str::headline($slug), 'slug' => $slug, 'status' => 'ACTIVE', 'shop_id' => $shop->id,
            'created_at' => now()->addSeconds(++$this->catalogClock), ...$data,
        ]);
        foreach ($variants as $i => $variant) {
            $this->insertRow('product_variants', [
                'product_id' => $id, 'sku' => "$slug-$i", 'combination_key' => "$slug-$i", 'status' => 'ACTIVE', ...$variant,
            ]);
        }

        return $id;
    }

    /**
     * Gắn tồn kho cho các biến thể của sản phẩm.
     *
     * @param  list<array{0: int, 1?: int, 2?: int}>  $stock  [quantity, reserved, sold] theo thứ tự sku của biến thể
     */
    protected function stock(string $product, array $stock): void
    {
        $variants = DB::table('product_variants')->where('product_id', $product)->orderBy('sku')->pluck('id');
        foreach ($stock as $i => $row) {
            $this->insertRow('inventories', ['variant_id' => $variants[$i], 'quantity' => $row[0],
                'reserved_quantity' => $row[1] ?? 0, 'sold_quantity' => $row[2] ?? 0]);
        }
    }

    /** Gắn một tag (tạo mới theo slug nếu chưa có) cho sản phẩm. */
    protected function tag(string $product, string $slug, string $status = 'ACTIVE'): string
    {
        $tag = DB::table('product_tags')->where('slug', $slug)->value('id')
            ?? $this->insertRow('product_tags', ['name' => Str::headline($slug), 'slug' => $slug, 'status' => $status, 'sort_order' => 0]);
        $this->insertRow('product_tag_mappings', ['product_id' => $product, 'tag_id' => $tag]);

        return $tag;
    }

    protected function media(string $product, int $sort = 0): string
    {
        return $this->insertRow('product_media', ['product_id' => $product, 'path' => "media/$product-$sort.png",
            'media_type' => 'image', 'sort_order' => $sort]);
    }

    /** @param array<string, string> $headers */
    protected function api(string $uri, array $headers = []): TestResponse
    {
        return $this->getJson('/api/public/'.self::newestByDefault($uri), $headers);
    }

    /**
     * Các test viết trước khi mặc định đổi sang relevance (SCRUM-75 bổ sung) giả định thứ tự mới nhất:
     * truyền rõ sort=newest cho products khi chưa có sort. Muốn thử mặc định thì gọi sort= rỗng hoặc getJson.
     */
    protected static function newestByDefault(string $uri): string
    {
        if (! str_starts_with($uri, 'products') || str_contains($uri, 'sort=')) {
            return $uri;
        }

        return $uri.(str_contains($uri, '?') ? '&' : '?').'sort=newest';
    }

    /** @return list<string> */
    protected function slugs(TestResponse $response, string $path = 'data.items'): array
    {
        return array_column($response->assertOk()->json($path) ?? [], 'slug');
    }

    /** Số truy vấn SQL một request phát sinh, để phát hiện N+1. */
    protected function countQueries(string $uri): int
    {
        DB::flushQueryLog();
        DB::enableQueryLog();
        $this->api($uri)->assertOk();
        $count = count(DB::getQueryLog());
        DB::disableQueryLog();

        return $count;
    }

    /** URI của mọi endpoint công khai, dùng cho các test cắt ngang. */
    protected static function publicEndpoints(): array
    {
        return ['home', 'categories', 'brands', 'banners', 'products', 'shops', 'shop-locations'];
    }
}
