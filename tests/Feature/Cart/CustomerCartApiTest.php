<?php

namespace Tests\Feature\Cart;

use App\Models\Shop;
use App\Models\User;
use App\Services\Cart\CustomerCart;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Feature\Cart\Concerns\BuildsCart;
use Tests\TestCase;

/**
 * Giỏ hàng của khách (SCRUM-91, SCRUM-93): thêm, sửa, xóa, chia theo shop, kiểm tra còn bán và tồn kho.
 */
class CustomerCartApiTest extends TestCase
{
    use BuildsCart;
    use RefreshDatabase;

    private Shop $shop;

    private User $buyer;

    protected function setUp(): void
    {
        parent::setUp();
        $this->shop = $this->openShop(['shop_name' => 'Shop Gỗ', 'slug' => 'shop-go']);
        $this->buyer = $this->customer();
    }

    public function test_guests_and_accounts_that_cannot_buy_are_rejected(): void
    {
        $variant = $this->sellable($this->shop, 'ban');

        $this->getJson('/api/customer/cart')->assertUnauthorized();
        $this->postJson('/api/customer/cart/items', ['variantId' => $variant])->assertUnauthorized();

        $unverified = User::factory()->unverified()->create();
        $unverified->assignRole('CUSTOMER');
        $this->addToCart($unverified, $variant)->assertForbidden();

        $locked = $this->customer();
        $locked->forceFill(['status' => User::STATUS_SUSPENDED])->save();
        $this->addToCart($locked, $variant)->assertForbidden();

        $ownerOnly = User::factory()->create();
        $ownerOnly->assignRole('SHOP_OWNER');
        $this->addToCart($ownerOnly, $variant)->assertForbidden();

        $this->assertSame(0, DB::table('cartdetails')->count());
    }

    public function test_adding_creates_the_cart_and_adding_again_merges_the_quantity(): void
    {
        $variant = $this->sellable($this->shop, 'ban-go', '19999.99', 10, 1, ['name' => 'Bàn gỗ']);

        $this->addToCart($this->buyer, $variant, 2)->assertCreated()
            ->assertJsonPath('message', 'Đã thêm sản phẩm vào giỏ hàng.')
            ->assertJsonPath('data.itemCount', 2);
        $data = $this->addToCart($this->buyer, $variant, 3)->assertCreated()->json('data');

        $this->assertSame(['id' => $this->shop->id, 'name' => 'Shop Gỗ', 'slug' => 'shop-go'], $data['shops'][0]['shop']);
        $item = $data['shops'][0]['items'][0];
        $this->assertSame([$variant, 'Bàn gỗ', 'ban-go', 5, 9, '19999.99', '99999.95', true, null],
            [$item['variantId'], $item['productName'], $item['productSlug'], $item['quantity'], $item['availableStock'],
                $item['price'], $item['lineTotal'], $item['purchasable'], $item['issue']]);
        $this->assertSame(['99999.95', '99999.95', 5], [$data['shops'][0]['subtotal'], $data['subtotal'], $data['itemCount']]);
        $this->assertSame(1, DB::table('carts')->count());
        $this->assertSame(1, DB::table('subcarts')->count());
        $this->assertSame(1, DB::table('cartdetails')->count());
    }

    public function test_items_are_grouped_by_shop_in_the_order_they_were_added(): void
    {
        $other = $this->openShop(['shop_name' => 'Shop Vải', 'slug' => 'shop-vai']);
        $this->travelTo(now()->subMinutes(2));
        $this->addToCart($this->buyer, $this->sellable($other, 'ao', '50000'))->assertCreated();
        $this->travelBack();
        $this->addToCart($this->buyer, $this->sellable($this->shop, 'ghe', '70000'))->assertCreated();
        $data = $this->addToCart($this->buyer, $this->sellable($other, 'quan', '30000'), 2)->assertCreated()->json('data');

        $this->assertSame(['shop-vai', 'shop-go'], array_map(fn (array $shop) => $shop['shop']['slug'], $data['shops']));
        $this->assertSame(['110000.00', '70000.00'], array_column($data['shops'], 'subtotal'));
        $this->assertSame(['180000.00', 4], [$data['subtotal'], $data['itemCount']]);
    }

    /** @return array<string, array{0: callable(self, string): void, 1: string}> */
    public static function notSellable(): array
    {
        $variant = fn (array $changes) => fn (self $test, string $id) => DB::table('product_variants')->where('id', $id)->update($changes);
        $product = fn (array $changes) => fn (self $test, string $id) => DB::table('products')
            ->where('id', DB::table('product_variants')->where('id', $id)->value('product_id'))->update($changes);

        return [
            'sản phẩm chờ duyệt' => [$product(['status' => 'PENDING']), 'Sản phẩm này hiện không thể mua.'],
            'biến thể ngừng bán' => [$variant(['status' => 'INACTIVE']), 'Sản phẩm này hiện không thể mua.'],
            'biến thể giá 0' => [$variant(['price' => 0]), 'Sản phẩm này hiện không thể mua.'],
            'shop đóng' => [fn (self $test) => $test->shop->forceFill(['status' => 'CLOSED'])->save(), 'Sản phẩm này hiện không thể mua.'],
            'sản phẩm của shop mình' => [fn (self $test) => $test->shop->forceFill(['owner_user_id' => $test->buyer->id])->save(),
                'Bạn không thể mua sản phẩm của cửa hàng mình.'],
        ];
    }

    #[DataProvider('notSellable')]
    public function test_products_that_cannot_be_bought_are_rejected(callable $change, string $message): void
    {
        $variant = $this->sellable($this->shop, 'ban');
        $change($this, $variant);

        $this->addToCart($this->buyer, $variant)->assertUnprocessable()->assertJsonPath('errors.variantId.0', $message);
        $this->assertSame(0, DB::table('cartdetails')->count());
    }

    public function test_unknown_variants_and_bad_quantities_are_rejected_with_vietnamese_messages(): void
    {
        $variant = $this->sellable($this->shop, 'ban');

        $this->addToCart($this->buyer, (string) Str::uuid())->assertUnprocessable()
            ->assertJsonPath('errors.variantId.0', 'Sản phẩm này hiện không thể mua.');
        $this->addToCart($this->buyer, 'khong-phai-uuid')->assertUnprocessable()
            ->assertJsonPath('errors.variantId.0', 'Phân loại sản phẩm không hợp lệ.');
        $this->addToCart($this->buyer, $variant, 0)->assertUnprocessable()->assertJsonPath('errors.quantity.0', 'Số lượng tối thiểu là 1.');
        $this->addToCart($this->buyer, $variant, CustomerCart::MAX_QUANTITY + 1)->assertUnprocessable()
            ->assertJsonPath('errors.quantity.0', 'Mỗi sản phẩm chỉ đặt tối đa 999.');
    }

    public function test_quantity_cannot_exceed_the_stock_that_can_be_sold(): void
    {
        $variant = $this->sellable($this->shop, 'ban', stock: 5, reserved: 2);
        $soldOut = $this->sellable($this->shop, 'ghe', stock: 3, reserved: 3);

        $this->addToCart($this->buyer, $variant, 4)->assertUnprocessable()
            ->assertJsonPath('errors.quantity.0', 'Chỉ còn 3 sản phẩm có thể mua.');
        $this->addToCart($this->buyer, $variant, 2)->assertCreated();
        $this->addToCart($this->buyer, $variant, 2)->assertUnprocessable()
            ->assertJsonPath('errors.quantity.0', 'Giỏ hàng đã có 2 sản phẩm này; chỉ còn 3 sản phẩm có thể mua.');
        $this->addToCart($this->buyer, $soldOut)->assertUnprocessable()->assertJsonPath('errors.quantity.0', 'Sản phẩm đã hết hàng.');
        $this->assertSame(2, (int) DB::table('cartdetails')->sum('quantity'));
    }

    public function test_quantity_can_be_changed_within_stock_and_always_lowered(): void
    {
        $variant = $this->sellable($this->shop, 'ban', stock: 6);
        $item = $this->addToCart($this->buyer, $variant, 5)->json('data.shops.0.items.0.id');

        $this->actingAs($this->buyer)->patchJson("/api/customer/cart/items/$item", ['quantity' => 6])->assertOk()
            ->assertJsonPath('data.shops.0.items.0.quantity', 6);
        $this->patchJson("/api/customer/cart/items/$item", ['quantity' => 7])->assertUnprocessable()
            ->assertJsonPath('errors.quantity.0', 'Chỉ còn 6 sản phẩm có thể mua.');
        $this->patchJson("/api/customer/cart/items/$item", ['quantity' => 0])->assertUnprocessable();

        // Shop bán bớt hàng: dòng giỏ vượt tồn vẫn giảm được để khách tự sửa.
        DB::table('inventories')->where('variant_id', $variant)->update(['quantity' => 2]);
        $this->patchJson("/api/customer/cart/items/$item", ['quantity' => 4])->assertOk()
            ->assertJsonPath('data.shops.0.items.0.issue', 'INSUFFICIENT_STOCK');
        // Không còn bán thì không tăng được, nhưng vẫn giảm được.
        DB::table('product_variants')->where('id', $variant)->update(['status' => 'INACTIVE']);
        $this->patchJson("/api/customer/cart/items/$item", ['quantity' => 5])->assertUnprocessable()
            ->assertJsonPath('errors.quantity.0', 'Sản phẩm này hiện không thể mua, vui lòng xóa khỏi giỏ.');
        $this->patchJson("/api/customer/cart/items/$item", ['quantity' => 1])->assertOk();
    }

    public function test_removing_the_last_item_of_a_shop_drops_that_shop_group(): void
    {
        $first = $this->addToCart($this->buyer, $this->sellable($this->shop, 'ban'))->json('data.shops.0.items.0.id');
        $this->addToCart($this->buyer, $this->sellable($this->shop, 'ghe'));

        $this->actingAs($this->buyer)->deleteJson("/api/customer/cart/items/$first")->assertOk()
            ->assertJsonPath('message', 'Đã xóa sản phẩm khỏi giỏ hàng.')
            ->assertJsonCount(1, 'data.shops.0.items');
        $second = DB::table('cartdetails')->value('id');
        $this->deleteJson("/api/customer/cart/items/$second")->assertOk()->assertJsonPath('data.shops', []);
        $this->assertSame(0, DB::table('subcarts')->count());
    }

    public function test_customers_cannot_touch_another_customers_cart(): void
    {
        $item = $this->addToCart($this->buyer, $this->sellable($this->shop, 'ban'), 2)->json('data.shops.0.items.0.id');
        $stranger = $this->customer();

        $this->actingAs($stranger)->getJson('/api/customer/cart')->assertOk()->assertJsonPath('data.shops', []);
        $this->patchJson("/api/customer/cart/items/$item", ['quantity' => 1])->assertNotFound()
            ->assertJsonPath('message', 'Không tìm thấy sản phẩm trong giỏ hàng.');
        $this->deleteJson("/api/customer/cart/items/$item")->assertNotFound();
        $this->assertSame(2, (int) DB::table('cartdetails')->where('id', $item)->value('quantity'));
    }

    public function test_the_cart_always_shows_current_price_stock_and_availability(): void
    {
        $price = $this->sellable($this->shop, 'doi-gia', '100000');
        $stopped = $this->sellable($this->shop, 'ngung-ban', '50000');
        $empty = $this->sellable($this->shop, 'het-hang', '20000');
        foreach ([$price, $stopped, $empty] as $variant) {
            $this->addToCart($this->buyer, $variant, 2);
            $this->travel(1)->seconds();
        }

        DB::table('product_variants')->where('id', $price)->update(['price' => 120000]);
        DB::table('products')->where('slug', 'ngung-ban')->update(['status' => 'INACTIVE']);
        DB::table('inventories')->where('variant_id', $empty)->update(['quantity' => 0]);
        $data = $this->actingAs($this->buyer)->getJson('/api/customer/cart')->assertOk()->json('data');

        $this->assertSame([[null, '240000.00'], ['UNAVAILABLE', '100000.00'], ['OUT_OF_STOCK', '40000.00']],
            array_map(fn (array $item) => [$item['issue'], $item['lineTotal']], $data['shops'][0]['items']));
        // Chỉ dòng còn mua được mới tính vào tạm tính.
        $this->assertSame(['240000.00', 2], [$data['subtotal'], $data['itemCount']]);
    }

    public function test_the_cart_does_not_expose_cost_price_or_internal_stock_figures(): void
    {
        $variant = $this->sellable($this->shop, 'ban', '100000', 10, 3, variant: ['cost_price' => '43210.98']);
        DB::table('inventories')->where('variant_id', $variant)->update(['sold_quantity' => 9173, 'low_stock_threshold' => 4242]);

        $json = $this->addToCart($this->buyer, $variant)->assertCreated()->getContent();

        foreach (['43210.98', 'cost', '9173', '4242', 'reserved', 'sold', 'threshold', 'owner'] as $secret) {
            $this->assertStringNotContainsStringIgnoringCase($secret, (string) $json);
        }
    }

    public function test_a_line_shows_the_variant_image_only_when_it_belongs_to_the_product(): void
    {
        $own = $this->sellable($this->shop, 'ao', product: ['thumbnail_url' => '/product-media/bia']);
        $ownMedia = $this->media((string) DB::table('product_variants')->where('id', $own)->value('product_id'));
        DB::table('product_variants')->where('id', $own)->update(['primary_media_id' => $ownMedia]);
        $other = $this->sellable($this->shop, 'quan', product: ['thumbnail_url' => '/product-media/quan']);
        DB::table('product_variants')->where('id', $other)->update(['primary_media_id' => $ownMedia]);

        $this->addToCart($this->buyer, $own);
        $this->travel(1)->seconds();
        $items = $this->addToCart($this->buyer, $other)->assertCreated()->json('data.shops.0.items');

        $this->assertSame(["/product-media/$ownMedia", '/product-media/quan'], array_column($items, 'thumbnailUrl'));
    }

    public function test_deleting_the_account_removes_its_cart(): void
    {
        $this->addToCart($this->buyer, $this->sellable($this->shop, 'ban'));

        $this->buyer->delete();

        $this->assertSame([0, 0, 0], [DB::table('carts')->count(), DB::table('subcarts')->count(), DB::table('cartdetails')->count()]);
    }
}
