<?php

namespace App\Services\Catalog;

use App\Enums\ShopStatus;
use App\Models\Shop;
use App\Models\User;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Throwable;

class ProductManagement
{
    public function __construct(
        private ProductCatalog $catalog,
        private ProductVariants $variants,
        private ProductMedia $media,
    ) {}

    private function lockShop(Shop $shop): void
    {
        $current = Shop::query()->whereKey($shop->id)->where('owner_user_id', $shop->owner_user_id)->lockForUpdate()->firstOrFail();
        abort_unless($current->status === ShopStatus::Active, 403, 'Chỉ cửa hàng đang hoạt động được quản lý sản phẩm.');
    }

    /** @param array<string,mixed> $data */
    public function save(Shop $shop, User $actor, ?string $product, array $data): string
    {
        $id = $product ?? (string) Str::uuid();
        $created = [];
        try {
            $removed = DB::transaction(function () use ($shop, $actor, $product, $id, $data, &$created) {
                $this->lockShop($shop);
                $fields = [
                    'name' => trim($data['name']), 'slug' => $data['slug'], 'category_id' => $data['category_id'] ?? null,
                    'description' => $data['description'] ?? null, 'status' => $data['status'], 'review_note' => null, 'updated_at' => now(),
                ];
                $owned = $this->catalog->owned($shop)->where('id', $id);
                if ($product !== null) {
                    $current = $owned->lockForUpdate()->firstOrFail();
                    $this->checkRevision($current->revision, (int) $data['revision']);
                }
                if ($fields['category_id'] !== null && ! $this->catalog->categories()->contains('id', $fields['category_id'])) {
                    throw ValidationException::withMessages(['category_id' => 'Danh mục không tồn tại hoặc đang bị ẩn.']);
                }
                try {
                    if ($product === null) {
                        DB::table('products')->insert($fields + ['id' => $id, 'shop_id' => $shop->id, 'created_at' => now()]);
                    } else {
                        $owned->update($fields + ['revision' => DB::raw('revision + 1')]);
                    }
                } catch (UniqueConstraintViolationException) {
                    throw ValidationException::withMessages(['slug' => 'Đường dẫn sản phẩm đã được sử dụng.']);
                }

                $this->variants->sync($id, $data['options'], $data['variants'], $actor);
                if ($data['status'] === 'PENDING') {
                    $this->catalog->assertReady([$id]);
                }

                return $this->media->sync($id, $data['media'], $data['uploads'] ?? [],
                    isset($data['cover']) ? (int) $data['cover'] : null, $created);
            });
        } catch (Throwable $e) {
            $this->media->remove($created);
            throw $e;
        }
        $this->media->remove($removed);

        return $id;
    }

    /** @param list<string> $ids */
    public function apply(Shop $shop, array $ids, string $action): void
    {
        $paths = DB::transaction(function () use ($shop, $ids, $action) {
            $this->lockShop($shop);
            $products = $this->catalog->owned($shop)->whereIn('id', $ids);
            $rows = (clone $products)->orderBy('id')->lockForUpdate()->get();
            abort_unless($rows->count() === count($ids), 404);
            if ($action === 'DELETE') {
                $this->variants->archive(DB::table('product_variants')->whereIn('product_id', $ids)
                    ->where('status', '<>', 'ARCHIVED')->pluck('id')->all());
                $media = DB::table('product_media')->whereIn('product_id', $ids);
                $paths = $media->pluck('path')->all();
                $media->delete();
                DB::table('product_options')->whereIn('product_id', $ids)->delete();
                DB::table('product_tag_mappings')->whereIn('product_id', $ids)->delete();
                $products->update([
                    'status' => 'ARCHIVED', 'archive_key' => DB::raw('id'),
                    'category_id' => null, 'brand_id' => null, 'thumbnail_url' => null,
                    'updated_at' => now(), 'revision' => DB::raw('revision + 1'),
                ]);

                return $paths;
            }

            $allowed = match ($action) {
                'PENDING' => ['DRAFT', 'REJECTED'],
                'ACTIVE' => ['INACTIVE'],
                'INACTIVE' => ['ACTIVE'],
                default => throw ValidationException::withMessages(['action' => 'Thao tác không hợp lệ.']),
            };
            foreach ($rows as $row) {
                if (! in_array($row->status, $allowed, true)) {
                    throw ValidationException::withMessages(['action' => "Không thể đổi trạng thái của “{$row->name}”. Kiểm tra trạng thái duyệt."]);
                }
            }
            if ($action !== 'INACTIVE') {
                $this->catalog->assertReady($ids);
            }
            $products->update(['status' => $action, 'review_note' => null, 'updated_at' => now(), 'revision' => DB::raw('revision + 1')]);

            return [];
        }, 3);
        $this->media->remove($paths);
    }

    public function review(string $id, int $revision, string $decision, ?string $note, User $admin): void
    {
        DB::transaction(function () use ($id, $revision, $decision, $note, $admin) {
            $product = DB::table('products')->where('id', $id)->where('status', '<>', 'ARCHIVED');
            $current = $product->lockForUpdate()->firstOrFail();
            abort_if($admin->shop?->id === $current->shop_id, 403);
            $this->checkRevision($current->revision, $revision);
            if ($current->status !== 'PENDING') {
                throw ValidationException::withMessages(['status' => 'Sản phẩm không còn chờ duyệt.']);
            }
            if ($decision === 'ACTIVE') {
                $this->catalog->assertReady([$id]);
            }
            $product->update([
                'status' => $decision, 'review_note' => $decision === 'REJECTED' ? $note : null,
                'revision' => $revision + 1, 'updated_at' => now(),
            ]);
        });
    }

    private function checkRevision(int $current, int $submitted): void
    {
        if ($current !== $submitted) {
            throw ValidationException::withMessages(['revision' => 'Sản phẩm đã thay đổi. Tải lại trang trước khi tiếp tục.']);
        }
    }
}
