<?php

namespace Database\Seeders;

use App\Enums\ShopStatus;
use App\Models\Shop;
use App\Models\User;
use App\Services\Inventory\Stock;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Dữ liệu mẫu cho trang chủ (SCRUM-70): một shop, banner, 3 danh mục gốc kèm danh mục con và 6 sản phẩm nổi bật.
 *
 * php artisan db:seed --class=StorefrontDemoSeeder
 *
 * Chạy lại không tạo trùng. Không chạy trên production.
 */
class StorefrontDemoSeeder extends Seeder
{
    public const OWNER_EMAIL = 'shop-demo@kala.local';

    private const ASSETS = __DIR__.'/assets/storefront';

    private const CATEGORIES = [
        'hoc-tap' => 'Học Tập',
        'my-pham' => 'Mỹ Phẩm',
        'dien-tu' => 'Điện tử',
    ];

    /** Danh mục con theo slug cha. */
    private const CHILDREN = [
        'hoc-tap' => ['sach' => 'Sách', 'dung-cu-hoc-tap' => 'Dụng cụ học tập'],
        'my-pham' => ['cham-soc-da' => 'Chăm sóc da', 'trang-diem' => 'Trang điểm'],
        'dien-tu' => ['dien-thoai' => 'Điện thoại', 'laptop' => 'Laptop'],
    ];

    /** Tên, danh mục, giá bán, giá gốc, điểm, lượt đánh giá, tồn kho; phần tử đầu là mới nhất. */
    private const PRODUCTS = [
        ['Samsung Galaxy A56 5G', 'dien-thoai', 500000, 600000, 4.8, 156, 100],
        ['Apple iPhone 16 128GB', 'dien-thoai', 400000, 480000, 4.9, 203, 100],
        ['Laptop ASUS Vivobook 15', 'laptop', 600000, 720000, 4.7, 98, 100],
        ['Kem chống nắng SPF50', 'cham-soc-da', 160000, 190000, 4.6, 67, 200],
        ['Serum Vitamin C 30ml', 'cham-soc-da', 180000, 220000, 4.8, 125, 200],
        ['Son môi Matte đỏ', 'trang-diem', 150000, 180000, 4.7, 89, 200],
    ];

    public function __construct(private Stock $stock) {}

    public function run(): void
    {
        if (app()->isProduction()) {
            $this->command?->warn('Bỏ qua dữ liệu mẫu trên production.');

            return;
        }

        $this->call(RoleSeeder::class);
        DB::transaction(function () {
            $owner = $this->owner();
            $shop = $this->shop($owner);
            $this->banner();
            $categories = $this->categories();
            $this->products($shop, $owner, $categories);
        });
    }

    private function owner(): User
    {
        $owner = User::query()->firstWhere('email', self::OWNER_EMAIL)
            ?? User::factory()->create(['name' => 'Kala Store', 'email' => self::OWNER_EMAIL]);
        if (! $owner->hasRole('SHOP_OWNER')) {
            $owner->assignRole('SHOP_OWNER');
        }

        return $owner;
    }

    private function shop(User $owner): Shop
    {
        return Shop::query()->firstWhere('slug', 'kala-store') ?? Shop::query()->create([
            'owner_user_id' => $owner->id, 'shop_name' => 'Kala Store', 'slug' => 'kala-store',
            'address_province' => 'Hà Nội', 'status' => ShopStatus::Active,
        ]);
    }

    private function banner(): void
    {
        if (DB::table('systembanners')->where('title', 'Tự hào trong tim')->exists()) {
            return;
        }

        DB::table('systembanners')->insert([
            'id' => (string) Str::uuid(), 'title' => 'Tự hào trong tim', 'priority' => 0, 'status' => 'ACTIVE',
            'image_url' => $this->image('banner-tu-hao-trong-tim.png'), 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    /** @return array<string, string> slug => id */
    private function categories(): array
    {
        $ids = [];
        foreach (array_keys(self::CATEGORIES) as $order => $slug) {
            $parent = $ids[$slug] = $this->category($slug, self::CATEGORIES[$slug], $order, null, $this->image("category-$slug.png"));
            foreach (array_keys(self::CHILDREN[$slug]) as $childOrder => $child) {
                $ids[$child] = $this->category($child, self::CHILDREN[$slug][$child], $childOrder, $parent, null);
            }
        }

        return $ids;
    }

    private function category(string $slug, string $name, int $order, ?string $parent, ?string $image): string
    {
        $id = DB::table('categories')->where('slug', $slug)->value('id');
        if ($id !== null) {
            return $id;
        }

        $id = (string) Str::uuid();
        DB::table('categories')->insert([
            'id' => $id, 'parent_id' => $parent, 'slug' => $slug, 'name' => $name, 'status' => 'ACTIVE',
            'sort_order' => $order, 'image_url' => $image, 'created_at' => now(), 'updated_at' => now(),
        ]);

        return $id;
    }

    /** @param array<string, string> $categories */
    private function products(Shop $shop, User $owner, array $categories): void
    {
        foreach (self::PRODUCTS as $i => [$name, $category, $price, $compare, $rating, $count, $quantity]) {
            $slug = Str::slug($name);
            if (DB::table('products')->where('slug', $slug)->exists()) {
                // Bản seed cũ gắn sản phẩm vào danh mục gốc.
                DB::table('products')->where('shop_id', $shop->id)->where('slug', $slug)
                    ->update(['category_id' => $categories[$category]]);

                continue;
            }

            $product = (string) Str::uuid();
            $variant = (string) Str::uuid();
            $time = now()->subMinutes($i);
            DB::table('products')->insert([
                'id' => $product, 'shop_id' => $shop->id, 'category_id' => $categories[$category],
                'name' => $name, 'slug' => $slug, 'status' => 'ACTIVE', 'is_featured' => true,
                'rating_average' => $rating, 'rating_count' => $count, 'created_at' => $time, 'updated_at' => $time,
            ]);
            // Sản phẩm một biến thể: tổ hợp thuộc tính rỗng, giống ProductVariants::sync().
            DB::table('product_variants')->insert([
                'id' => $variant, 'product_id' => $product, 'sku' => Str::upper(Str::limit($slug, 20, '')),
                'price' => $price, 'compare_price' => $compare, 'status' => 'ACTIVE',
                'combination_key' => hash('sha256', '[]'), 'created_at' => $time, 'updated_at' => $time,
            ]);
            $this->stock->initialize($variant, $quantity, $owner, fromImport: false);
        }
    }

    /** Chép ảnh mẫu sang disk public, trả về URL /storage/... */
    private function image(string $file): string
    {
        $path = "demo/$file";
        if (! Storage::disk('public')->exists($path)) {
            Storage::disk('public')->put($path, (string) file_get_contents(self::ASSETS."/$file"));
        }

        return '/storage/'.$path;
    }
}
