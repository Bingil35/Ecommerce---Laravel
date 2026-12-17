<?php

namespace Tests\Feature\Catalog;

use App\Enums\CatalogSection;
use App\Models\Shop;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Feature\Shops\Concerns\CreatesImageUploads;
use Tests\TestCase;

class AdminCatalogTest extends TestCase
{
    use CreatesImageUploads, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        Storage::fake('public');
    }

    private function admin(): User
    {
        $admin = User::factory()->create();
        $admin->assignRole('ADMIN');

        return $admin;
    }

    private function item(string $section, string $name, array $extra = []): string
    {
        $data = ['name' => $name, 'status' => 'ACTIVE', 'sort_order' => 10, ...$extra];
        if ($section === 'banners') {
            $data['image'] = $this->png();
        }
        $this->post("/admin/catalog/$section", $data)->assertRedirect()->assertSessionHasNoErrors();

        $catalog = CatalogSection::from($section);

        return DB::table($catalog->table())->where($catalog->nameColumn(), $name)->sole()->id;
    }

    private function product(?string $category, string $status = 'ACTIVE'): string
    {
        $id = (string) Str::uuid();
        DB::table('products')->insert([
            'id' => $id, 'shop_id' => Shop::factory()->active()->create()->id, 'name' => 'Áo '.$status,
            'slug' => $id, 'status' => $status, 'category_id' => $category,
        ]);
        DB::table('product_variants')->insert([
            'id' => (string) Str::uuid(), 'product_id' => $id, 'sku' => 'A', 'combination_key' => 'a', 'price' => 100,
        ]);

        return $id;
    }

    /** Dữ liệu công khai mà trang chủ đọc qua API. */
    private function public(string $uri): array
    {
        return $this->getJson("/api/public/$uri")->assertOk()->json('data');
    }

    public function test_only_verified_active_admin_can_manage_content(): void
    {
        $url = '/admin/catalog';
        $this->get($url)->assertRedirect(route('login'));
        $user = User::factory()->create();
        $user->assignRole('SHOP_OWNER');
        $this->actingAs($user)->get($url)->assertForbidden();
        $this->post("$url/categories")->assertForbidden();
        $this->put("$url/products/".Str::uuid().'/labels')->assertForbidden();
        $admin = $this->admin();
        $admin->forceFill(['email_verified_at' => null])->save();
        $this->actingAs($admin)->get($url)->assertRedirect(route('verification.notice'));
        $admin->lock(User::STATUS_BANNED);
        $this->actingAs($admin)->get($url)->assertForbidden();
        $this->actingAs($this->admin())->post("$url/users")->assertNotFound();
    }

    public static function sections(): array
    {
        return [['categories'], ['brands'], ['banners'], ['product_tags']];
    }

    #[DataProvider('sections')]
    public function test_crud_status_order_and_image_lifecycle(string $section): void
    {
        $this->actingAs($this->admin());
        $upload = $section !== 'product_tags';
        $data = ['name' => 'Áo đẹp', 'sort_order' => 5, 'status' => 'ACTIVE'];
        $root = "/admin/catalog/$section";
        $catalog = CatalogSection::from($section);
        $table = $catalog->table();
        if ($upload) {
            $this->post($root, [...$data, 'image' => $this->uploaded('x.png', 'not an image')])
                ->assertSessionHasErrors('image');
        }
        if ($section === 'banners') {
            $this->post($root, $data)->assertSessionHasErrors('image');
        }
        $id = $this->item($section, 'Áo đẹp', $upload ? ['image' => $this->png()] : []);
        $other = $this->item($section, 'Mục khác', ['sort_order' => 6]);
        $url = "$root/$id";
        $before = DB::table($table)->find($id);
        if ($section !== 'banners') {
            $this->assertSame('ao-dep', $before->slug);
            $this->post($root, $data)->assertSessionHasErrors('slug');
        }
        if ($upload) {
            Storage::disk('public')->assertExists(Str::after($catalog->image($before), '/storage/'));
            $data['image'] = $this->png();
        }
        $this->post($url, [...$data, 'name' => 'Đã sửa', '_method' => 'put'])->assertSessionHasNoErrors()->assertRedirect();
        $after = DB::table($table)->find($id);
        $this->assertSame('Đã sửa', $after->{$catalog->nameColumn()});
        $this->assertSame(5, (int) $after->{$catalog->sortColumn()});
        if ($upload) {
            Storage::disk('public')->assertMissing(Str::after($catalog->image($before), '/storage/'));
            Storage::disk('public')->assertExists(Str::after($catalog->image($after), '/storage/'));
        }
        $this->patch("$url/status", ['status' => 'INVALID'])->assertSessionHasErrors('status');
        $this->patch("$url/status", ['status' => 'INACTIVE'])->assertRedirect();
        $this->get("/admin/catalog?tab=$section")->assertInertia(fn (Assert $page) => $page
            ->component('admin/catalog')->where('tab', $section)
            ->where("sections.$section.0.id", $id)->where("sections.$section.0.name", 'Đã sửa')
            ->where("sections.$section.0.status", 'INACTIVE')->where("sections.$section.0.sort_order", 5)
            ->where("sections.$section.1.id", $other)
            ->when($upload, fn (Assert $page) => $page->where("sections.$section.0.image_url", $catalog->image($after))));
        if ($section !== 'product_tags') {
            $this->assertSame([$other], array_column($this->public('home')[$section], 'id'));
            $this->patch("$url/status", ['status' => 'ACTIVE'])->assertRedirect();
            $this->assertSame([$id, $other], array_column($this->public('home')[$section], 'id'));
        }
        $this->delete($url)->assertRedirect()->assertSessionHasNoErrors();
        $this->assertDatabaseMissing($table, ['id' => $id]);
        if ($upload) {
            Storage::disk('public')->assertMissing(Str::after($catalog->image($after), '/storage/'));
        }
    }

    public function test_category_tree_cannot_cycle_and_hidden_ancestor_hides_whole_branch(): void
    {
        $this->actingAs($this->admin());
        $root = $this->item('categories', 'Gốc');
        $child = $this->item('categories', 'Con', ['parent_id' => $root]);
        $leaf = $this->item('categories', 'Cháu', ['parent_id' => $child]);
        $product = $this->product($leaf);
        $data = ['name' => 'Gốc', 'sort_order' => 0, 'status' => 'ACTIVE'];
        foreach ([$root, $leaf, (string) Str::uuid()] as $parent) {
            $this->put("/admin/catalog/categories/$root", [...$data, 'parent_id' => $parent])->assertSessionHasErrors('parent_id');
        }
        foreach ([$root, $leaf] as $id) {
            $this->delete("/admin/catalog/categories/$id")->assertSessionHasErrors('item');
        }
        $this->assertSame($leaf, $this->public('categories')[0]['children'][0]['children'][0]['id']);
        $this->assertSame([$product], array_column($this->public('products?category=goc')['items'], 'id'));
        $this->patch("/admin/catalog/categories/$root/status", ['status' => 'INACTIVE'])->assertRedirect();
        $this->assertSame([], $this->public('categories'));
        $this->assertSame([], $this->public('products')['items']);
        $this->getJson('/api/public/products?category=chau')->assertNotFound();
        $this->getJson('/api/public/products?category[]=chau')->assertUnprocessable();
        $this->put("/admin/catalog/categories/$child", [...$data, 'name' => 'Con', 'parent_id' => null])->assertSessionHasNoErrors();
        $tree = $this->public('categories');
        $this->assertSame([$child, $leaf], [$tree[0]['id'], $tree[0]['children'][0]['id']]);
        $this->assertSame([$product], array_column($this->public('products')['items'], 'id'));
    }

    public function test_product_labels_sync_atomically_and_storefront_only_exposes_visible_content(): void
    {
        $this->actingAs($this->admin());
        $product = $this->product(null);
        $this->product(null, 'DRAFT');
        $brand = $this->item('brands', 'Sen');
        $first = $this->item('product_tags', 'Mới');
        $second = $this->item('product_tags', 'Đặc biệt', ['sort_order' => 2]);
        $url = "/admin/catalog/products/$product/labels";
        $empty = ['original_brand_id' => null, 'original_tag_ids' => []];
        $assigned = ['original_brand_id' => $brand, 'original_tag_ids' => [$second, $first]];
        $this->put($url, [...$empty, 'brand_id' => $brand, 'tag_ids' => [$first, $second]])->assertSessionHasNoErrors()->assertRedirect();
        $this->putJson($url, [...$assigned, 'brand_id' => (string) Str::uuid(), 'tag_ids' => []])->assertJsonValidationErrors('brand_id');
        foreach ([[$first, $first], [(string) Str::uuid()]] as $invalid) {
            $this->putJson($url, [...$assigned, 'tag_ids' => $invalid])->assertUnprocessable();
        }
        $this->get('/admin/catalog?tab=products&search='.$product)->assertInertia(fn (Assert $page) => $page
            ->has('products.data', 1)->has("assignments.$product", 2));
        $this->delete("/admin/catalog/brands/$brand")->assertSessionHasErrors('item');
        $items = $this->public('products?brand=sen')['items'];
        $this->assertSame([$product], array_column($items, 'id'));
        $this->assertSame($brand, $items[0]['brand']['id']);
        $this->assertSame(['Đặc biệt', 'Mới'], array_column($items[0]['tags'], 'name'));
        $this->patch("/admin/catalog/product_tags/$second/status", ['status' => 'INACTIVE'])->assertRedirect();
        $items = $this->public('products')['items'];
        $this->assertCount(1, $items);
        $this->assertSame(['Mới'], array_column($items[0]['tags'], 'name'));
        $this->patch("/admin/catalog/brands/$brand/status", ['status' => 'INACTIVE'])->assertRedirect();
        $this->assertSame([], $this->public('brands'));
        $this->assertSame([], $this->public('products')['items']);
        $this->getJson('/api/public/products?brand=sen')->assertNotFound();
        $this->put($url, [...$assigned, 'brand_id' => null, 'tag_ids' => []])->assertSessionHasNoErrors();
        $this->assertDatabaseCount('product_tag_mappings', 0);
        $items = $this->public('products')['items'];
        $this->assertSame([[$product], []], [array_column($items, 'id'), $items[0]['tags']]);
        $this->put($url, [...$empty, 'tag_ids' => [$first]])->assertSessionHasNoErrors();
        $this->delete("/admin/catalog/product_tags/$first")->assertSessionHasNoErrors();
        $this->assertDatabaseCount('product_tag_mappings', 0);
        DB::table('shops')->update(['status' => 'PAUSED']);
        $this->assertSame([], $this->public('products')['items']);
    }

    public function test_stale_label_form_cannot_overwrite_another_admins_changes(): void
    {
        $this->actingAs($this->admin());
        $product = $this->product(null);
        $first = $this->item('product_tags', 'Mới');
        $second = $this->item('product_tags', 'Đặc biệt');
        $url = "/admin/catalog/products/$product/labels";
        $snapshot = ['original_brand_id' => null, 'original_tag_ids' => []];

        $this->putJson($url, [...$snapshot, 'tag_ids' => [$first]])->assertRedirect();
        $this->actingAs($this->admin())->putJson($url, [...$snapshot, 'tag_ids' => [$second]])
            ->assertJsonValidationErrors('original_tag_ids');
        $this->assertSame([$first], DB::table('product_tag_mappings')->where('product_id', $product)->pluck('tag_id')->all());

        $this->putJson($url, [...$snapshot, 'original_tag_ids' => [$first], 'tag_ids' => [$first, $second]])->assertRedirect();
        $this->assertDatabaseCount('product_tag_mappings', 2);
    }

    public function test_catalog_image_validation_matches_the_advertised_upload_limit(): void
    {
        $this->actingAs($this->admin());
        $page = $this->get('/admin/catalog')->assertInertia(fn (Assert $page) => $page
            ->where('maxUploadKiB', fn (int $limit) => $limit > 0 && $limit <= 5120));
        $limit = $page->inertiaProps('maxUploadKiB');
        $this->assertLessThanOrEqual(UploadedFile::getMaxFilesize(), $limit * 1024);
        $postMax = ini_parse_quantity((string) ini_get('post_max_size'));
        if ($postMax > 0) {
            $this->assertLessThan($postMax, $limit * 1024);
        }

        $data = ['name' => 'Banner', 'status' => 'ACTIVE', 'sort_order' => 0];
        $png = (string) base64_decode(self::$png1x1);
        $oversized = $this->uploaded('banner.png', str_pad($png, $limit * 1024 + 1, "\0"));
        $atLimit = $this->uploaded('banner.png', str_pad($png, $limit * 1024, "\0"));

        $this->postJson('/admin/catalog/banners', [...$data, 'image' => $oversized])
            ->assertJsonValidationErrors('image');
        $this->post('/admin/catalog/banners', [...$data, 'image' => $atLimit])
            ->assertRedirect()->assertSessionHasNoErrors();
    }
}
