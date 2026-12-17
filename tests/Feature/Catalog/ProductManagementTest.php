<?php

namespace Tests\Feature\Catalog;

use App\Models\Shop;
use App\Models\User;
use App\Services\Catalog\CatalogSheet;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Feature\Shops\Concerns\CreatesImageUploads;
use Tests\TestCase;

class ProductManagementTest extends TestCase
{
    use CreatesImageUploads, RefreshDatabase;

    private const ROOT = '/shop-owner/products';

    private User $owner;

    private User $admin;

    private Shop $shop;

    private string $category;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        Storage::fake('local');
        $this->category = (string) Str::uuid();
        DB::table('categories')->insert(['id' => $this->category, 'slug' => 'ao', 'name' => 'Áo']);
        $this->admin = User::factory()->create();
        $this->admin->assignRole('ADMIN');
        $this->owner = $this->seller();
        $this->shop = $this->owner->shop;
        $this->actingAs($this->owner);
    }

    private function seller(): User
    {
        $user = User::factory()->create();
        $user->assignRole('SHOP_OWNER');
        Shop::factory()->active()->create(['owner_user_id' => $user->id]);

        return $user;
    }

    private function data(string $slug = 'ao-xanh'): array
    {
        return [
            'name' => 'Áo xanh', 'slug' => $slug, 'category_id' => $this->category, 'status' => 'PENDING',
            'options' => [['name' => 'Màu', 'values' => ['Xanh', 'Đỏ']], ['name' => 'Cỡ', 'values' => ['S', 'M']]],
            'variants' => [
                ['sku' => 'XS', 'values' => ['Xanh', 'S'], 'price' => '123.45', 'compare_at_price' => '150.00', 'stock' => 7, 'status' => 'ACTIVE'],
                ['sku' => 'DM', 'values' => ['Đỏ', 'M'], 'price' => '120', 'stock' => 2, 'status' => 'INACTIVE'],
            ],
            'media' => [],
        ];
    }

    private function create(string $slug = 'ao-xanh', string $status = 'PENDING'): string
    {
        $this->post(self::ROOT, [...$this->data($slug), 'status' => $status])->assertSessionHasNoErrors()->assertRedirect(self::ROOT);

        return DB::table('products')->where('slug', $slug)->where('status', $status)->sole()->id;
    }

    private function edit(string $id): array
    {
        $data = $this->data();
        $data['revision'] = DB::table('products')->where('id', $id)->value('revision');
        foreach ($data['variants'] as &$v) {
            $v['id'] = DB::table('product_variants')->where('product_id', $id)->where('sku', $v['sku'])->value('id');
            unset($v['stock']);
        }

        return $data;
    }

    public function test_create_read_approve_toggle_edit_and_delete(): void
    {
        $root = self::ROOT;
        $this->get("$root/create")->assertInertia(fn (Assert $page) => $page->component('shop-owner/product-editor')->where('product', null));
        $id = $this->create();
        $this->get("$root?search=XS")->assertInertia(fn (Assert $page) => $page->where('products.data.0.variant_count', 2));
        $this->get("$root/$id")->assertInertia(fn (Assert $page) => $page->where('product.status', 'PENDING')
            ->where('product.variants.1.values', ['Xanh', 'S'])->where('product.variants.1.stock', 7)
            ->where('product.variants.1.compare_at_price', fn ($price) => (float) $price === 150.0)
            ->where('product.options.0.values', ['Xanh', 'Đỏ']));
        $this->assertDatabaseHas('product_variants', ['product_id' => $id, 'sku' => 'XS', 'compare_price' => 150]);
        $this->assertDatabaseCount('inventory_movements', 2);
        $this->patchJson("$root/$id/status", ['status' => 'ACTIVE'])->assertUnprocessable();
        $this->patchJson("/admin/product-reviews/$id", ['status' => 'ACTIVE', 'revision' => 1])->assertForbidden();
        $this->getJson('/api/public/products')->assertJsonCount(0, 'data.items');
        $this->actingAs($this->admin)->get('/admin/product-reviews')->assertInertia(fn (Assert $page) => $page->where('products.data.0.id', $id));
        $this->get("/admin/product-reviews/$id")->assertInertia(fn (Assert $page) => $page->where('review', true));
        $this->patch("/admin/product-reviews/$id", ['status' => 'ACTIVE', 'revision' => 1])->assertSessionHasNoErrors();
        $this->getJson('/api/public/products')->assertJsonPath('data.items.0.id', $id)->assertJsonPath('data.items.0.price', '123.45')
            ->assertJsonPath('data.items.0.comparePrice', '150.00');
        $this->actingAs($this->owner);
        foreach (['INACTIVE', 'ACTIVE'] as $target) {
            $this->patch("$root/$id/status", ['status' => $target])->assertSessionHasNoErrors();
            $this->assertDatabaseHas('products', ['id' => $id, 'status' => $target]);
        }
        $data = $this->edit($id);
        $variant = $data['variants'][0]['id'];
        $data['variants'][0]['price'] = '130';
        $data['variants'][0]['sku'] = 'New';
        $data['variants'][0]['values'] = ['Xanh', 'M'];
        $removed = array_pop($data['variants'])['id'];
        $this->put("$root/$id", $data)->assertRedirect(self::ROOT)->assertSessionHasNoErrors();
        $this->assertDatabaseHas('products', ['id' => $id, 'status' => 'PENDING']);
        $this->assertDatabaseHas('product_variants', ['id' => $variant, 'price' => 130, 'sku' => 'New']);
        $this->assertDatabaseHas('inventories', ['variant_id' => $variant, 'quantity' => 7]);
        $this->assertDatabaseHas('product_variants', ['id' => $removed, 'sku' => 'DM', 'status' => 'ARCHIVED']);
        $this->get("$root?search=DM")->assertInertia(fn (Assert $page) => $page->has('products.data', 0));
        $this->get("$root/$id")->assertInertia(fn (Assert $page) => $page->has('product.variants', 1));
        $history = "$root/inventory/$removed/history";
        $this->getJson($history)->assertOk()->assertJsonPath('data.0.quantity_after', 2);
        $this->patchJson("$root/inventory/$removed", ['delta' => 1, 'reason' => 'Adjustment'])->assertNotFound();
        $this->actingAs($this->seller())->getJson($history)->assertNotFound();
        $this->actingAs($this->owner);

        // An archived SKU and combination can be used by a new variant without replacing history.
        $data['revision'] = DB::table('products')->where('id', $id)->value('revision');
        $data['variants'][] = $this->data()['variants'][1];
        $this->put("$root/$id", $data)->assertSessionHasNoErrors();
        $this->assertSame(2, DB::table('product_variants')->where('product_id', $id)->where('sku', 'DM')->count());
        $this->getJson('/api/public/products')->assertJsonCount(0, 'data.items');
        $this->delete("$root/$id")->assertRedirect()->assertSessionHasNoErrors();
        foreach (['product_options', 'product_option_values', 'variant_option_values'] as $table) {
            $this->assertDatabaseCount($table, 0);
        }
        $this->assertDatabaseHas('products', ['id' => $id, 'status' => 'ARCHIVED']);
        $this->get("$root/$id")->assertNotFound();
        $this->assertDatabaseCount('inventory_movements', 3);
        $this->getJson("$root/inventory/$variant/history")->assertOk()->assertJsonPath('data.0.quantity_after', 7);
        $this->create('ao-xanh', 'DRAFT');
    }

    public function test_archive_migration_rolls_back_reused_keys_without_losing_stock_history(): void
    {
        $root = self::ROOT;
        $archivedProduct = $this->create(status: 'DRAFT');
        $this->delete("$root/$archivedProduct")->assertSessionHasNoErrors();
        $product = $this->create(status: 'DRAFT');

        $data = $this->edit($product);
        $archived = array_pop($data['variants']);
        $data['status'] = 'DRAFT';
        $this->put("$root/$product", $data)->assertSessionHasNoErrors();
        $data['revision']++;
        $data['variants'][] = $this->data()['variants'][1];
        $this->put("$root/$product", $data)->assertSessionHasNoErrors();

        $variants = DB::table('product_variants')->where('product_id', $product);
        $live = (clone $variants)->where('sku', $archived['sku'])->where('status', 'INACTIVE')->sole();
        $otherProductVariant = DB::table('product_variants')->where('product_id', $archivedProduct)->where('sku', $live->sku)->sole();
        $movements = DB::table('inventory_movements')->orderBy('id')->get()->all();

        $migration = require database_path('migrations/2026_12_12_030000_add_product_archive_keys.php');
        $migration->down();

        $this->assertFalse(Schema::hasColumn('products', 'archive_key'));
        $this->assertFalse(Schema::hasColumn('product_variants', 'archive_key'));
        $this->assertTrue(Schema::hasIndex('products', ['slug'], 'unique'));
        $this->assertTrue(Schema::hasIndex('product_variants', ['product_id', 'sku'], 'unique'));
        $this->assertTrue(Schema::hasIndex('product_variants', ['product_id', 'combination_key'], 'unique'));

        $this->assertDatabaseHas('products', ['id' => $product, 'slug' => 'ao-xanh']);
        $this->assertDatabaseHas('products', ['id' => $archivedProduct, 'status' => 'ARCHIVED']);
        $this->assertDatabaseHas('product_variants', [
            'id' => $live->id, 'sku' => $live->sku, 'combination_key' => $live->combination_key,
        ]);
        $this->assertDatabaseHas('product_variants', [
            'id' => $otherProductVariant->id, 'sku' => $otherProductVariant->sku, 'combination_key' => $otherProductVariant->combination_key,
        ]);
        $archivedVariant = (clone $variants)->where('id', $archived['id'])->sole();
        $this->assertNotSame($live->sku, $archivedVariant->sku);
        $this->assertNotSame($live->combination_key, $archivedVariant->combination_key);
        $this->assertEquals($movements, DB::table('inventory_movements')->orderBy('id')->get()->all());
        $this->assertDatabaseHas('inventories', ['variant_id' => $archivedVariant->id, 'quantity' => 2]);
    }

    public function test_stale_edits_and_stale_approval_fail_and_rejection_cannot_be_bypassed(): void
    {
        $id = $this->create();
        $payload = $this->edit($id);
        $url = self::ROOT."/$id";
        $this->post($url, ['_method' => 'put', 'payload' => json_encode($payload)])->assertSessionHasNoErrors();
        $this->putJson($url, $payload)->assertJsonValidationErrors('revision');
        $this->actingAs($this->admin)->patchJson("/admin/product-reviews/$id", ['status' => 'ACTIVE', 'revision' => 1])->assertJsonValidationErrors('revision');
        $this->patch("/admin/product-reviews/$id", ['status' => 'REJECTED', 'revision' => 2, 'note' => 'Sửa ảnh'])->assertSessionHasNoErrors();
        $this->actingAs($this->owner)->patchJson("$url/status", ['status' => 'ACTIVE'])->assertUnprocessable();
        $this->assertDatabaseHas('products', ['review_note' => 'Sửa ảnh', 'status' => 'REJECTED']);
        $this->patch("$url/status", ['status' => 'PENDING'])->assertSessionHasNoErrors();
        $this->assertDatabaseHas('products', ['status' => 'PENDING', 'review_note' => null]);
    }

    public function test_shop_boundaries_cover_ids_nested_records_and_atomic_bulk_actions(): void
    {
        $root = self::ROOT;
        $a = $this->create('first', 'DRAFT');
        $b = $this->create('second', 'DRAFT');
        $other = $this->seller();
        $foreign = $this->actingAs($other)->create('foreign', 'DRAFT');
        $this->get($root)->assertInertia(fn (Assert $page) => $page->has('products.data', 1)->where('products.data.0.id', $foreign));
        $this->get("$root/$a")->assertNotFound();
        $this->put("$root/$a", $this->edit($a))->assertNotFound();
        $this->delete("$root/$a")->assertNotFound();
        $this->patch("$root/$a/status", ['status' => 'PENDING'])->assertNotFound();
        $this->put("$root/$foreign", $this->edit($a))->assertNotFound();
        $this->actingAs($this->owner)->patch("$root/bulk", ['action' => 'DELETE', 'ids' => [$a, $foreign]])->assertNotFound();
        $this->assertDatabaseCount('products', 3);
        $this->patch("$root/bulk", ['action' => 'PENDING', 'ids' => [$a, $b]])->assertSessionHasNoErrors();
        $this->assertSame(2, DB::table('products')->where('status', 'PENDING')->count());
        $this->patchJson("$root/bulk", ['action' => 'ACTIVE', 'ids' => [$a, $b]])->assertUnprocessable();
        $this->patch("$root/bulk", ['action' => 'DELETE', 'ids' => [$a, $b]])->assertSessionHasNoErrors();
        $this->assertSame(2, DB::table('products')->where('status', 'ARCHIVED')->count());
        $this->assertDatabaseHas('products', ['id' => $foreign, 'status' => 'DRAFT']);
        $this->shop->update(['status' => 'PAUSED']);
        $this->post($root, $this->data())->assertForbidden();
        $this->actingAs(User::factory()->create())->post($root, $this->data())->assertForbidden();
    }

    public function test_malformed_combinations_skus_prices_and_unready_products_roll_back(): void
    {
        foreach ([
            ['variants.1.values', ['Xanh', 'S']], ['variants.0.values', ['Xanh']], ['variants.0.values', ['Sai', 'S']],
            ['variants.1.sku', 'xs'], ['options.1.name', 'MÀU'], ['options.0.values.1', 'XANH'],
            ['variants.0.price', '1.999'], ['variants.0.price', 0], ['variants.0.compare_at_price', '123.44'],
            ['variants.0.status', 'INACTIVE'], ['category_id', null], ['status', 'ACTIVE'],
        ] as [$field, $value]) {
            $data = $this->data();
            data_set($data, $field, $value);
            $this->postJson(self::ROOT, $data)->assertUnprocessable();
            $this->assertDatabaseCount('products', 0);
        }
        $this->assertDatabaseCount('inventories', 0);
        $this->assertDatabaseCount('product_option_values', 0);
        $this->assertDatabaseCount('inventory_movements', 0);
    }

    public function test_reservations_and_sales_prevent_destructive_changes(): void
    {
        $id = $this->create();
        $second = $this->create('other');
        $payload = $this->edit($id);
        $held = $payload['variants'][1]['id'];
        DB::table('inventories')->where('variant_id', $held)->update(['reserved_quantity' => 1]);
        array_pop($payload['variants']);
        $this->putJson(self::ROOT."/$id", $payload)->assertJsonValidationErrors('variants');
        $this->patchJson(self::ROOT.'/bulk', ['ids' => [$second, $id], 'action' => 'DELETE'])->assertUnprocessable();
        $this->assertDatabaseCount('products', 2);
        DB::table('inventories')->where('variant_id', $held)->update(['reserved_quantity' => 0, 'sold_quantity' => 1]);
        $this->deleteJson(self::ROOT."/$id")->assertJsonValidationErrors('variants');
        $this->assertDatabaseCount('product_variants', 4);
    }

    public function test_imported_zero_price_draft_can_be_edited_but_cannot_be_submitted_or_activated(): void
    {
        $csv = implode(',', CatalogSheet::HEADERS)."\n".<<<'CSV'
            ao-xanh,Shirt,ao,,XS,0,0,"{""Mau"":""Blue""}"
            ao-xanh,Shirt,ao,,DM,120,0,"{""Mau"":""Red""}"
            CSV;
        $file = UploadedFile::fake()->createWithContent('products.csv', $csv);
        $this->postJson(route('shop-owner.products.import.store'), ['file' => $file])->assertCreated();
        $product = DB::table('products')->sole();
        $root = self::ROOT."/$product->id";
        $variants = DB::table('product_variants')->orderBy('price')->get()
            ->map(fn ($variant) => [
                'id' => $variant->id, 'sku' => $variant->sku, 'price' => (string) $variant->price,
                'status' => 'ACTIVE', 'values' => [$variant->sku === 'XS' ? 'Blue' : 'Red'],
            ])->all();
        $data = [
            'name' => $product->name, 'slug' => $product->slug, 'category_id' => $this->category,
            'description' => 'Updated draft', 'status' => 'DRAFT', 'revision' => $product->revision,
            'options' => [['name' => 'Mau', 'values' => ['Blue', 'Red']]], 'variants' => $variants, 'media' => [],
        ];
        $this->put($root, $data)->assertSessionHasNoErrors();
        $this->assertDatabaseHas('products', ['id' => $product->id, 'description' => 'Updated draft']);
        $this->assertDatabaseHas('product_variants', ['id' => $variants[0]['id'], 'price' => 0]);
        $this->putJson($root, [...$data, 'revision' => $product->revision + 1, 'status' => 'PENDING'])
            ->assertJsonValidationErrors('variants.0.price');
        $this->patchJson("$root/status", ['status' => 'PENDING'])->assertJsonValidationErrors('status');
        DB::table('products')->where('id', $product->id)->update(['status' => 'INACTIVE']);
        $this->patchJson("$root/status", ['status' => 'ACTIVE'])->assertJsonValidationErrors('status');
    }

    public function test_private_media_order_cover_removal_and_file_cleanup(): void
    {
        $root = self::ROOT;
        $data = [...$this->data(), 'media' => [['upload' => 0], ['upload' => 1]], 'cover' => 1];
        $this->post($root, ['payload' => json_encode($data), 'uploads' => [$this->png(), $this->png()]])->assertSessionHasNoErrors();
        $id = DB::table('products')->sole()->id;
        [$a, $b] = DB::table('product_media')->orderBy('sort_order')->get()->all();
        $this->assertTrue((bool) $b->is_cover);
        $this->assertNotNull($a->created_at);
        $this->assertSame("/product-media/$b->id", DB::table('products')->value('thumbnail_url'));
        $this->get("/product-media/$a->id")->assertOk();
        $other = $this->seller();
        $this->actingAs($other)->get("/product-media/$a->id")->assertNotFound();
        $this->post($root, [...$this->data('steal'), 'media' => [['id' => $a->id]], 'cover' => 0])->assertNotFound();
        $this->actingAs($this->admin)->patch("/admin/product-reviews/$id", ['revision' => 1, 'status' => 'ACTIVE'])->assertSessionHasNoErrors();
        $this->actingAs($other)->getJson('/api/public/products')->assertJsonPath('data.items.0.thumbnailUrl', "/product-media/$b->id");
        $this->get("/product-media/$b->id")->assertOk();
        $this->actingAs($this->owner);
        $data = [...$this->edit($id), 'media' => [['id' => $b->id], ['id' => $a->id]], 'cover' => 1];
        $this->put("$root/$id", $data)->assertSessionHasNoErrors();
        $this->assertDatabaseHas('product_media', ['id' => $a->id, 'sort_order' => 1, 'is_cover' => true]);
        $this->assertDatabaseHas('products', ['id' => $id, 'thumbnail_url' => "/product-media/$a->id"]);
        $this->actingAs($other)->get("/product-media/$b->id")->assertNotFound();
        $this->actingAs($this->owner);
        $this->put("$root/$id", [...$this->edit($id), 'media' => [['id' => $a->id]], 'cover' => 0])->assertSessionHasNoErrors();
        Storage::disk('local')->assertMissing($b->path);
        Storage::disk('local')->assertExists($a->path);
        $this->delete("$root/$id")->assertSessionHasNoErrors();
        Storage::disk('local')->assertMissing($a->path);
        $this->assertDatabaseHas('products', ['id' => $id, 'status' => 'ARCHIVED', 'thumbnail_url' => null]);
    }

    public function test_default_variant_and_video_without_cover_can_be_saved_but_video_cannot_be_a_cover(): void
    {
        $video = UploadedFile::fake()->create('clip.mp4', 20, 'video/mp4');
        $payload = [
            'name' => 'Áo trơn', 'slug' => '', 'status' => 'DRAFT', 'options' => [],
            'variants' => [['sku' => 'AO', 'price' => '25000', 'compare_at_price' => null, 'status' => 'ACTIVE', 'values' => []]],
            'media' => [['upload' => 0]], 'cover' => null,
        ];
        $this->post(self::ROOT, ['payload' => json_encode($payload), 'uploads' => [$video]])->assertSessionHasNoErrors()->assertRedirect(self::ROOT);
        $product = DB::table('products')->sole();
        $this->assertSame('ao-tron', $product->slug);
        $media = DB::table('product_media')->sole();
        $this->assertSame('video', $media->media_type);
        $this->assertFalse((bool) $media->is_cover);
        $this->assertNull($product->thumbnail_url);
        $payload['variants'][0]['id'] = DB::table('product_variants')->sole()->id;
        $this->putJson(self::ROOT."/$product->id", [...$payload, 'revision' => 1, 'media' => [['id' => $media->id]], 'cover' => 0])
            ->assertJsonValidationErrors('media');
        $this->assertDatabaseHas('products', ['id' => $product->id, 'revision' => 1]);
        Storage::disk('local')->assertExists($media->path);
    }

    public function test_private_video_supports_byte_ranges_without_bypassing_authorization(): void
    {
        $id = $this->create(status: 'DRAFT');
        $media = (string) Str::uuid();
        $path = "products/$id/clip.mp4";
        Storage::disk('local')->put($path, '0123456789');
        DB::table('product_media')->insert([
            'id' => $media, 'product_id' => $id, 'path' => $path, 'media_type' => 'video', 'sort_order' => 0,
        ]);
        $url = "/product-media/$media";

        $this->get($url)->assertOk()->assertHeader('Accept-Ranges', 'bytes')->assertHeader('Content-Length', '10');
        $this->head($url, ['Range' => 'bytes=2-4'])->assertOk()->assertHeader('Content-Length', '10');
        $this->actingAs($this->admin);
        $partial = $this->get($url, ['Range' => 'bytes=2-4'])
            ->assertStatus(206)->assertHeader('Content-Range', 'bytes 2-4/10')->assertHeader('Content-Length', '3')
            ->assertHeader('X-Content-Type-Options', 'nosniff');
        $this->assertTrue($partial->headers->hasCacheControlDirective('private'));
        $this->assertTrue($partial->headers->hasCacheControlDirective('no-store'));
        ob_start();
        $partial->baseResponse->sendContent();
        $this->assertSame('234', ob_get_clean());
        $this->get($url, ['Range' => 'bytes=7-'])->assertStatus(206)->assertHeader('Content-Range', 'bytes 7-9/10');
        $this->get($url, ['Range' => 'bytes=-2'])->assertStatus(206)->assertHeader('Content-Range', 'bytes 8-9/10');
        $this->get($url, ['Range' => 'bytes=10-12'])->assertStatus(416)->assertHeader('Content-Range', 'bytes */10');
        $this->actingAs($this->seller())->get($url, ['Range' => 'bytes=2-4'])->assertNotFound();
    }

    public function test_invalid_upload_or_cover_never_leaves_files(): void
    {
        $payload = [...$this->data(), 'media' => [['upload' => 0]], 'cover' => 2];
        $this->post(self::ROOT, [...$payload, 'uploads' => [$this->png()]])->assertSessionHasErrors('media');
        $this->post(self::ROOT, [...$payload, 'uploads' => [$this->uploaded('image.jpg', 'bogus')]])->assertSessionHasErrors('uploads.0');
        $this->assertDatabaseCount('product_media', 0);
        $this->assertDatabaseCount('products', 0);
        $this->assertSame([], Storage::disk('local')->allFiles());
    }
}
