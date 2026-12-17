<?php

namespace Tests\Feature\Admin;

use App\Enums\ShopStatus;
use App\Models\Shop;
use App\Models\User;
use App\Services\Admin\AccountShopManagement;
use App\Services\Admin\ModerationNotifications;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Tests\TestCase;

class ProductModerationTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private Shop $shop;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        config(['inertia.ssr.enabled' => false, 'app.locale' => 'en']);
        $this->admin = User::factory()->create();
        $this->admin->assignRole('ADMIN');
        $this->shop = Shop::factory()->active()->create();
        $this->actingAs($this->admin);
    }

    private function product(string $status = 'PENDING', bool $ready = true, ?Shop $shop = null): string
    {
        $id = (string) Str::uuid();
        $category = (string) Str::uuid();
        DB::table('categories')->insert(['id' => $category, 'name' => 'Danh mục '.$category, 'slug' => $category, 'status' => 'ACTIVE']);
        DB::table('products')->insert([
            'id' => $id, 'shop_id' => ($shop ?? $this->shop)->id, 'name' => 'Sản phẩm '.$id,
            'slug' => $id, 'category_id' => $category, 'status' => $status, 'revision' => 1,
        ]);
        $variant = (string) Str::uuid();
        DB::table('product_variants')->insert(['id' => $variant, 'product_id' => $id, 'sku' => $variant, 'combination_key' => 'default', 'status' => 'ACTIVE', 'price' => $ready ? 100000 : 0]);
        DB::table('inventories')->insert(['id' => (string) Str::uuid(), 'variant_id' => $variant, 'quantity' => 5]);

        return $id;
    }

    private function payload(array $ids, string $status = 'ACTIVE'): array
    {
        return ['products' => array_map(fn ($id) => ['id' => $id, 'revision' => 1], $ids), 'status' => $status, 'note' => 'Nội dung chưa phù hợp'];
    }

    public function test_closed_shop_products_are_excluded_from_review(): void
    {
        $hidden = $this->product();
        $this->shop->update(['status' => ShopStatus::Closed]);
        $visible = $this->product(shop: Shop::factory()->active()->create());

        $this->getJson('/api/admin/products/pending')->assertJsonCount(1, 'data.data')->assertJsonPath('data.data.0.id', $visible);
        $this->get('/admin/product-reviews')->assertInertia(fn (Assert $page) => $page->has('products.data', 1)->where('products.data.0.id', $visible));
        $this->get('/admin/product-reviews/'.$hidden)->assertNotFound();
    }

    public function test_admin_can_search_pending_products_and_approve_multiple_shops_atomically(): void
    {
        $first = $this->product();
        $otherShop = Shop::factory()->active()->create();
        $second = $this->product(shop: $otherShop);
        $this->product('ACTIVE');
        $this->getJson('/api/admin/products/pending?search='.urlencode($this->shop->shop_name))
            ->assertOk()->assertJsonCount(1, 'data.data')->assertJsonPath('data.data.0.id', $first);
        $this->get('/admin/product-reviews')->assertInertia(fn (Assert $page) => $page->component('admin/product-reviews')->has('products.data', 2));
        $before = DB::table('inventories')->orderBy('id')->get()->toJson();
        $this->patchJson('/api/admin/products/review-bulk', $this->payload([$first, $second]))->assertOk();
        foreach ([$first, $second] as $id) {
            $this->assertDatabaseHas('products', ['id' => $id, 'status' => 'ACTIVE', 'revision' => 2, 'review_note' => null]);
        }
        $this->assertDatabaseHas('notifications', ['user_id' => $this->shop->owner_user_id, 'reference_id' => $first, 'reference_type' => 'PRODUCT']);
        $this->assertDatabaseHas('notifications', ['user_id' => $otherShop->owner_user_id, 'reference_id' => $second]);
        $this->assertSame($before, DB::table('inventories')->orderBy('id')->get()->toJson());
        $this->assertDatabaseCount('notifications', 2);
        $this->getJson('/api/public/home')->assertOk()
            ->assertJsonPath('data.newProducts', fn (array $products) => collect($products)->contains('id', $first));
    }

    #[DataProvider('invalidProducts')]
    public function test_one_invalid_item_prevents_every_status_and_notification_change(string $kind): void
    {
        $first = $this->product();
        $second = $this->product($kind === 'already reviewed' ? 'ACTIVE' : 'PENDING', $kind !== 'unready');
        $payload = $this->payload([$first, $second]);
        if ($kind === 'stale') {
            DB::table('products')->where('id', $second)->update(['revision' => 2]);
        }
        if ($kind === 'missing') {
            $payload['products'][1]['id'] = (string) Str::uuid();
        }
        $this->patchJson('/api/admin/products/review-bulk', $payload)->assertStatus($kind === 'missing' ? 404 : 422);
        $this->assertDatabaseHas('products', ['id' => $first, 'status' => 'PENDING', 'revision' => 1]);
        $this->assertDatabaseCount('notifications', 0);
    }

    public static function invalidProducts(): array
    {
        return [['stale'], ['already reviewed'], ['missing'], ['unready']];
    }

    public function test_bulk_rejection_requires_a_reason_and_repeat_requests_do_not_duplicate_notifications(): void
    {
        $ids = [$this->product(), $this->product()];
        $payload = $this->payload($ids, 'REJECTED');
        $this->patchJson('/api/admin/products/review-bulk', [...$payload, 'note' => ''])->assertUnprocessable()->assertJsonValidationErrors('note');
        $this->patchJson('/api/admin/products/review-bulk', $payload)->assertOk();
        $this->patchJson('/api/admin/products/review-bulk', $payload)->assertUnprocessable();
        foreach ($ids as $id) {
            $this->assertDatabaseHas('products', ['id' => $id, 'status' => 'REJECTED', 'review_note' => 'Nội dung chưa phù hợp']);
        }
        $this->assertDatabaseCount('notifications', 2);
    }

    public function test_single_review_uses_the_same_notification_and_validation_rules(): void
    {
        $id = $this->product();
        $this->patchJson('/api/admin/products/'.$id.'/review', ['status' => 'REJECTED', 'revision' => 1, 'note' => ''])
            ->assertUnprocessable()->assertJsonPath('errors.note.0', 'Vui lòng nhập lý do từ chối.');
        $this->patchJson('/api/admin/products/'.$id.'/review', ['status' => 'ACTIVE', 'revision' => 1])->assertOk();
        $this->assertDatabaseHas('notifications', ['reference_id' => $id]);
        $this->assertDatabaseCount('notifications', 1);
    }

    public function test_self_review_is_forbidden_even_inside_a_bulk_request(): void
    {
        $other = $this->product();
        $shop = Shop::factory()->active()->create(['owner_user_id' => $this->admin->id]);
        $own = $this->product(shop: $shop);
        $this->patchJson('/api/admin/products/review-bulk', $this->payload([$other, $own]))->assertForbidden();
        $this->assertDatabaseHas('products', ['id' => $other, 'status' => 'PENDING']);
        $this->assertDatabaseCount('notifications', 0);
    }

    public function test_notification_failure_rolls_back_the_entire_batch(): void
    {
        $ids = [$this->product(), $this->product()];
        $real = $this->app->make(ModerationNotifications::class);
        $sent = 0;
        $this->mock(ModerationNotifications::class)->shouldReceive('send')->twice()->andReturnUsing(function (...$arguments) use ($real, &$sent): void {
            if (++$sent === 2) {
                throw new RuntimeException('Simulated failure after the first notification was stored.');
            }
            $real->send(...$arguments);
        });
        $this->patchJson('/api/admin/products/review-bulk', $this->payload($ids))->assertServerError();
        foreach ($ids as $id) {
            $this->assertDatabaseHas('products', ['id' => $id, 'status' => 'PENDING', 'revision' => 1]);
        }
        $this->assertDatabaseCount('notifications', 0);
    }

    public function test_duplicate_ids_and_oversized_batches_are_rejected_before_writing(): void
    {
        $id = $this->product();
        $this->patchJson('/api/admin/products/review-bulk', $this->payload([$id, $id]))
            ->assertUnprocessable()->assertJsonValidationErrors('products.0.id');
        $this->patchJson('/api/admin/products/review-bulk', $this->payload(array_fill(0, 101, $id)))
            ->assertUnprocessable()->assertJsonValidationErrors('products');
        $this->assertDatabaseHas('products', ['id' => $id, 'status' => 'PENDING']);
        $this->assertDatabaseCount('notifications', 0);
    }

    public function test_suspending_shop_or_owner_removes_an_approved_product_from_storefront_without_deleting_it(): void
    {
        $id = $this->product('ACTIVE');
        $this->getJson('/api/public/home')->assertOk()->assertJsonPath('data.newProducts.0.id', $id);
        $management = $this->app->make(AccountShopManagement::class);
        $this->patchJson('/api/admin/shops/'.$this->shop->id.'/status', ['status' => 'SUSPENDED', 'note' => 'Tạm ngừng bán',
            'version' => $management->shopData($this->shop)['version']])->assertOk();
        $this->getJson('/api/public/home')->assertOk()->assertJsonCount(0, 'data.newProducts');
        $this->assertDatabaseHas('products', ['id' => $id, 'status' => 'ACTIVE']);
        $this->shop->refresh()->update(['status' => ShopStatus::Active]);
        $this->getJson('/api/public/home')->assertOk()->assertJsonPath('data.newProducts.0.id', $id);
        $owner = $this->shop->owner;
        $this->patchJson('/api/admin/users/'.$owner->id.'/status', ['status' => 'BANNED', 'version' => $management->userData($owner)['version']])->assertOk();
        $this->getJson('/api/public/home')->assertOk()->assertJsonCount(0, 'data.newProducts');
    }
}
