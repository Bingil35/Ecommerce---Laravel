<?php

namespace Tests\Feature\Catalog;

use App\Enums\ShopStatus;
use App\Models\Shop;
use App\Models\User;
use App\Services\Catalog\CatalogSheet;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class ShopCatalogStatusTest extends TestCase
{
    use RefreshDatabase;

    public function test_owner_can_pause_and_resume_sales_without_changing_catalog_or_inventory(): void
    {
        [$user, $shop] = $this->owner(ShopStatus::Active);
        $this->actingAs($user)->postJson(route('shop-owner.products.import.store'), ['file' => $this->csv()])
            ->assertCreated();
        $product = DB::table('products')->where('shop_id', $shop->id)->first();
        $inventory = DB::table('inventories')->first();

        $url = route('shop-owner.products.selling-status');
        $this->patch($url, ['paused' => true])->assertRedirect(route('shop-owner.products.index'));
        $this->assertSame(ShopStatus::Paused, $shop->refresh()->status);
        $this->assertFalse(Shop::query()->openForSales()->whereKey($shop->id)->exists());
        $this->postJson(route('shop-owner.products.import.store'), ['file' => $this->csv('blocked')])->assertForbidden();
        $this->get(route('shop-owner.products.export', 'csv'))->assertOk();

        $this->withoutVite()->get(route('shop-owner.products.index'))->assertInertia(
            fn (Assert $page) => $page->where('shopStatus', 'PAUSED')->where('importUrl', null)->where('sellingStatusUrl', $url)
        );

        $this->patch($url, ['paused' => false])->assertRedirect(route('shop-owner.products.index'));
        $this->assertTrue(Shop::query()->openForSales()->whereKey($shop->id)->exists());
        $this->assertEquals($product, DB::table('products')->where('shop_id', $shop->id)->first());
        $this->assertEquals($inventory, DB::table('inventories')->first());
        $this->postJson(route('shop-owner.products.import.store'), ['file' => $this->csv('resumed')])->assertCreated();
    }

    #[DataProvider('restrictedStatuses')]
    public function test_restricted_shop_cannot_self_reopen_import_or_export(ShopStatus $status): void
    {
        [$user, $shop] = $this->owner($status);
        $this->actingAs($user)->patchJson(route('shop-owner.products.selling-status'), ['paused' => false])
            ->assertForbidden();
        $this->getJson(route('shop-owner.products.import'))->assertForbidden();
        $this->postJson(route('shop-owner.products.import.store'), ['file' => $this->csv()])->assertForbidden();
        $this->getJson(route('shop-owner.products.export', 'csv'))->assertForbidden();
        $this->assertFalse(Shop::query()->openForSales()->whereKey($shop->id)->exists());
        $this->assertDatabaseCount('products', 0);
    }

    public static function restrictedStatuses(): array
    {
        return [
            'suspended' => [ShopStatus::Suspended],
            'closed' => [ShopStatus::Closed],
        ];
    }

    public function test_locked_owner_is_not_eligible_for_sales_even_if_shop_is_active(): void
    {
        [$user, $shop] = $this->owner(ShopStatus::Active);
        $user->lock(User::STATUS_BANNED);
        $this->actingAs($user)->postJson(route('shop-owner.products.import.store'), ['file' => $this->csv()])
            ->assertForbidden();

        $this->assertSame(ShopStatus::Active, $shop->refresh()->status);
        $this->assertFalse(Shop::query()->openForSales()->whereKey($shop->id)->exists());
    }

    public function test_account_deletion_after_import_closes_shop_and_retains_catalog_ids(): void
    {
        [$user, $shop] = $this->owner(ShopStatus::Active);
        $this->actingAs($user)->postJson(route('shop-owner.products.import.store'), ['file' => $this->csv()])
            ->assertCreated();
        $productId = DB::table('products')->where('shop_id', $shop->id)->value('id');
        $variantId = DB::table('product_variants')->where('product_id', $productId)->value('id');

        $this->delete(route('profile.destroy'), ['password' => 'password'])->assertRedirect(route('home'));

        $this->assertGuest();
        $this->assertModelMissing($user);
        $this->assertDatabaseHas('shops', [
            'id' => $shop->id,
            'owner_user_id' => null,
            'status' => 'CLOSED',
            'phone' => null,
            'email' => null,
            'address' => null,
        ]);
        $this->assertDatabaseHas('products', ['id' => $productId, 'shop_id' => $shop->id]);
        $this->assertDatabaseHas('product_variants', ['id' => $variantId, 'product_id' => $productId]);
        $this->assertDatabaseHas('inventories', ['variant_id' => $variantId, 'quantity' => 4]);
        $this->assertFalse(Shop::query()->openForSales()->whereKey($shop->id)->exists());
    }

    /** @return array{User, Shop} */
    private function owner(ShopStatus $status): array
    {
        $user = User::factory()->create();
        $user->assignRole('SHOP_OWNER');

        return [$user, Shop::factory()->create(['owner_user_id' => $user->id, 'status' => $status])];
    }

    private function csv(string $slug = 'product'): UploadedFile
    {
        $header = implode(',', CatalogSheet::HEADERS);

        return UploadedFile::fake()->createWithContent('products.csv', "$header\n$slug,Product,,,SKU,12,4,\n");
    }
}
