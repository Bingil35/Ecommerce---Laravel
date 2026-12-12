<?php

namespace Tests\Feature\Inventory;

use App\Models\Shop;
use App\Models\User;
use App\Services\Inventory\Stock;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class InventoryTest extends TestCase
{
    use RefreshDatabase;

    public function test_stock_counts_alerts_and_history_follow_successful_adjustments(): void
    {
        $this->freezeTime();
        [$owner, $shop] = $this->owner();
        $variant = $this->variant($shop, $owner, 9);
        $otherVariant = $this->variant($shop, $owner, 0);
        app(Stock::class)->reserveForCheckout($variant, 4, User::factory()->create());

        $this->actingAs($owner)
            ->getJson(route('shop-owner.products.inventory.index', ['low_stock' => 1]))
            ->assertOk()->assertJsonCount(0, 'data');

        $update = route('shop-owner.products.inventory.update', $variant);
        $this->patchJson($update, ['delta' => -3, 'reason' => 'Hàng hỏng', 'low_stock_threshold' => 2])
            ->assertOk()
            ->assertJsonPath('data.quantity', 6)
            ->assertJsonPath('data.reserved_quantity', 4)
            ->assertJsonPath('data.available_quantity', 2)
            ->assertJsonPath('data.low_stock', 1);

        $this->getJson(route('shop-owner.products.inventory.index', ['low_stock' => 1]))
            ->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.variant_id', $variant);

        $this->getJson(route('shop-owner.products.inventory.history', $variant))
            ->assertOk()->assertJsonCount(3, 'data')
            ->assertJsonPath('data.0.actor_id', $owner->id)
            ->assertJsonPath('data.0.actor_name', $owner->name)
            ->assertJsonPath('data.0.created_at', now()->toIso8601String())
            ->assertJsonPath('data.0.reason', 'Hàng hỏng')
            ->assertJsonPath('data.0.quantity_before', 9)
            ->assertJsonPath('data.0.quantity_after', 6)
            ->assertJsonPath('data.0.reserved_before', 4)
            ->assertJsonPath('data.0.reserved_after', 4)
            ->assertJsonPath('data.1.type', 'checkout')
            ->assertJsonPath('data.2.type', 'import');
        $this->getJson(route('shop-owner.products.inventory.history', $otherVariant))
            ->assertOk()->assertJsonCount(0, 'data');

        $this->patchJson($update, ['delta' => 5, 'reason' => 'Nhập bổ sung'])
            ->assertOk()->assertJsonPath('data.low_stock_threshold', 2)->assertJsonPath('data.low_stock', 0);
        $this->patchJson($update, ['low_stock_threshold' => 7, 'reason' => 'Tăng ngưỡng'])
            ->assertOk()->assertJsonPath('data.quantity', 11)->assertJsonPath('data.low_stock', 1);
        $this->patchJson($update, ['low_stock_threshold' => null, 'reason' => 'Tắt cảnh báo'])
            ->assertOk()->assertJsonPath('data.low_stock_threshold', null)->assertJsonPath('data.low_stock', 0);
    }

    public function test_invalid_or_unavailable_adjustments_never_change_stock_or_history(): void
    {
        [$owner, $shop] = $this->owner();
        $variant = $this->variant($shop, $owner, 8);
        app(Stock::class)->reserveForCheckout($variant, 7, $owner);
        $url = route('shop-owner.products.inventory.update', $variant);

        $this->actingAs($owner)->patchJson($url, ['delta' => -2, 'reason' => 'Kiểm kho', 'low_stock_threshold' => 1])
            ->assertUnprocessable()->assertJsonValidationErrors('delta');
        $this->patchJson($url, ['delta' => Stock::MAX_QUANTITY, 'reason' => 'Kiểm kho'])
            ->assertUnprocessable()->assertJsonValidationErrors('delta');
        $this->patchJson($url, ['reason' => 'Kiểm kho'])->assertUnprocessable()->assertJsonValidationErrors('delta');
        $this->patchJson($url, ['delta' => 1])->assertUnprocessable()->assertJsonValidationErrors('reason');
        $this->patchJson($url, ['delta' => 0, 'reason' => 'Kiểm kho'])->assertUnprocessable()->assertJsonValidationErrors('delta');
        $this->patchJson($url, ['low_stock_threshold' => -1, 'reason' => 'Kiểm kho'])
            ->assertUnprocessable()->assertJsonValidationErrors('low_stock_threshold');

        $this->assertDatabaseHas('inventories', [
            'variant_id' => $variant, 'quantity' => 8, 'reserved_quantity' => 7, 'low_stock_threshold' => null,
        ]);
        $this->assertDatabaseCount('inventory_movements', 2);
    }

    public function test_checkout_checks_the_current_balance_and_an_outer_rollback_reverts_reservations_and_history(): void
    {
        [$owner, $shop] = $this->owner();
        $variant = $this->variant($shop, $owner, 5);
        $buyer = User::factory()->create();
        $stock = app(Stock::class);

        try {
            DB::transaction(function () use ($stock, $variant, $buyer): void {
                $stock->reserveForCheckout($variant, 3, $buyer);
                $stock->reserveForCheckout($variant, 3, $buyer);
            });
            $this->fail('The second reservation should exceed the available stock.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('quantity', $exception->errors());
        }

        $this->assertDatabaseHas('inventories', ['variant_id' => $variant, 'quantity' => 5, 'reserved_quantity' => 0]);
        $this->assertDatabaseCount('inventory_movements', 1);

        $stock->adjust($shop, $variant, $owner, -2, 'Điều chỉnh sau kiểm kê', []);
        $stock->reserveForCheckout($variant, 3, $buyer);
        $this->assertDatabaseHas('inventories', ['variant_id' => $variant, 'quantity' => 3, 'reserved_quantity' => 3]);
        $this->assertDatabaseCount('inventory_movements', 3);
    }

    public function test_inventory_routes_require_an_authenticated_owner_and_scope_variants_to_the_shop(): void
    {
        [$owner, $shop] = $this->owner();
        [$otherOwner, $otherShop] = $this->owner();
        $ownVariant = $this->variant($shop, $owner, 1);
        $foreignVariant = $this->variant($otherShop, $otherOwner, 2);
        $index = route('shop-owner.products.inventory.index');
        $history = route('shop-owner.products.inventory.history', $foreignVariant);
        $update = route('shop-owner.products.inventory.update', $foreignVariant);

        $this->getJson($index)->assertUnauthorized();
        $this->actingAs(User::factory()->create())->getJson($index)->assertForbidden();
        $admin = User::factory()->create();
        $admin->assignRole('ADMIN');
        $this->actingAs($admin)->getJson($index)->assertForbidden();

        $this->actingAs($owner)->getJson($index)->assertOk()
            ->assertJsonCount(1, 'data')->assertJsonPath('data.0.variant_id', $ownVariant);
        $this->getJson($history)->assertNotFound();
        $this->patchJson($update, ['delta' => 10, 'reason' => 'Không được phép', 'shop_id' => $otherShop->id])
            ->assertNotFound();
        $this->assertDatabaseHas('inventories', ['variant_id' => $foreignVariant, 'quantity' => 2]);
        $this->assertDatabaseCount('inventory_movements', 2);
    }

    public function test_owner_can_open_the_inventory_and_history_pages_and_submit_an_inertia_update(): void
    {
        [$owner, $shop] = $this->owner();
        $variant = $this->variant($shop, $owner, 2);
        $index = route('shop-owner.products.inventory.index');
        $this->withoutVite();

        $this->actingAs($owner)->get($index)->assertInertia(fn (Assert $page) => $page
            ->component('shop-owner/inventory')->where('inventory.data.0.variant_id', $variant));
        $this->from($index)->patch(route('shop-owner.products.inventory.update', $variant), [
            'delta' => 1, 'reason' => 'Nhập hàng',
        ], ['X-Inertia' => 'true', 'Accept' => 'text/html'])->assertStatus(303)->assertRedirect($index);
        $this->get(route('shop-owner.products.inventory.history', $variant))
            ->assertInertia(fn (Assert $page) => $page->component('shop-owner/inventory-history')
                ->where('variant.variant_id', $variant)->where('movements.data.0.quantity_after', 3)
                ->where('inventoryUrl', $index));
    }

    public function test_low_stock_list_returns_to_last_valid_page_after_adjustment(): void
    {
        [$owner, $shop] = $this->owner();
        for ($i = 0; $i < 26; $i++) {
            $this->variant($shop, $owner, 1);
        }
        DB::table('inventories')->update(['low_stock_threshold' => 1]);

        $lastPage = route('shop-owner.products.inventory.index', ['low_stock' => 1, 'page' => 2]);
        $firstPage = route('shop-owner.products.inventory.index', ['low_stock' => 1, 'page' => 1]);
        $variant = $this->actingAs($owner)->getJson($lastPage)->assertOk()->assertJsonCount(1, 'data')->json('data.0.variant_id');

        $this->patchJson(route('shop-owner.products.inventory.update', $variant), ['delta' => 1, 'reason' => 'Nhập hàng'])
            ->assertOk();

        $this->get($lastPage)->assertRedirect($firstPage);
        $this->withoutVite()->get($firstPage)->assertInertia(fn (Assert $page) => $page
            ->where('lowStock', true)->where('inventory.current_page', 1)->has('inventory.data', 25));
    }

    public function test_inventory_history_pagination_retains_list_context(): void
    {
        [$owner, $shop] = $this->owner();
        $variant = $this->variant($shop, $owner, 1);
        $stock = app(Stock::class);
        for ($i = 0; $i < 25; $i++) {
            $stock->adjust($shop, $variant, $owner, 1, 'Nhập hàng', []);
        }

        $query = ['variant' => $variant, 'inventory_page' => 2, 'low_stock' => 1];
        $history = route('shop-owner.products.inventory.history', $query);
        $next = route('shop-owner.products.inventory.history', $query + ['page' => 2]);
        $back = route('shop-owner.products.inventory.index', ['low_stock' => 1, 'page' => 2]);
        $this->withoutVite()->actingAs($owner)->get($history)->assertInertia(fn (Assert $page) => $page
            ->where('inventoryUrl', $back)->where('movements.next_page_url', $next));
        $this->get($next)->assertInertia(fn (Assert $page) => $page
            ->where('inventoryUrl', $back)->where('movements.current_page', 2));
    }

    /** @return array{User, Shop} */
    private function owner(): array
    {
        $user = User::factory()->create();
        $user->assignRole('SHOP_OWNER');

        return [$user, Shop::factory()->create(['owner_user_id' => $user->id])];
    }

    private function variant(Shop $shop, User $actor, int $quantity): string
    {
        $product = (string) Str::uuid();
        $variant = (string) Str::uuid();
        DB::table('products')->insert(['id' => $product, 'shop_id' => $shop->id, 'slug' => $product, 'name' => 'Áo']);
        DB::table('product_variants')->insert([
            'id' => $variant, 'product_id' => $product, 'sku' => 'AO-M', 'price' => 10, 'combination_key' => hash('sha256', 'M'),
        ]);
        app(Stock::class)->initialize($variant, $quantity, $actor);

        return $variant;
    }
}
