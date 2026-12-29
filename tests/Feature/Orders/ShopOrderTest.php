<?php

namespace Tests\Feature\Orders;

use App\Models\Shop;
use App\Models\User;
use App\Services\Admin\ModerationNotifications;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia as Assert;
use Ramsey\Uuid\Uuid;
use Tests\Feature\Cart\Concerns\BuildsCart;
use Tests\TestCase;

class ShopOrderTest extends TestCase
{
    use BuildsCart;
    use RefreshDatabase;

    private User $buyer;

    private User $seller;

    private string $order;

    private string $own;

    private string $other;

    private string $variant;

    private string $variantMedia;

    private string $productMedia;

    private string $color;

    protected function setUp(): void
    {
        parent::setUp();

        $this->buyer = $this->customer();
        $this->seller = User::factory()->create();
        $this->seller->assignRole('SHOP_OWNER');
        $competitor = User::factory()->create();
        $competitor->assignRole('SHOP_OWNER');
        $first = $this->openShop(['owner_user_id' => $this->seller->id]);
        $second = $this->openShop(['owner_user_id' => $competitor->id]);

        $address = $this->buyer->addresses()->forceCreate([
            'recipient_name' => 'Lê Minh Anh', 'recipient_phone' => '0912345678',
            'province_city' => 'Hà Nội', 'ward' => 'Phường Hoàn Kiếm', 'address_detail' => 'Số 10', 'is_default' => true,
        ]);
        $this->variant = $this->sellable($first, 'ly', '100000', product: ['name' => 'Ly gốm']);
        $product = (string) DB::table('product_variants')->where('id', $this->variant)->value('product_id');
        $this->variantMedia = $this->media($product, 1);
        $this->productMedia = $this->media($product);
        DB::table('products')->where('id', $product)->update(['thumbnail_url' => '/product-media/'.$this->productMedia]);
        DB::table('product_variants')->where('id', $this->variant)->update(['primary_media_id' => $this->variantMedia]);
        foreach ([['Màu sắc', 'Kem'], ['Dung tích', '250 ml']] as $position => [$name, $value]) {
            $option = $this->insertRow('product_options', ['product_id' => $product, 'name' => $name, 'sort_order' => $position]);
            $valueId = $this->insertRow('product_option_values', ['product_option_id' => $option, 'value' => $value]);
            DB::table('variant_option_values')->insert(['variant_id' => $this->variant, 'option_value_id' => $valueId]);
            if ($position === 0) {
                $this->color = $valueId;
            }
        }
        $another = $this->sellable($second, 'ao', '80000', product: ['name' => 'Áo linen']);
        $this->addToCart($this->buyer, $this->variant, 2)->assertCreated();
        $cart = $this->addToCart($this->buyer, $another)->assertCreated()->json('data.shops');

        $this->order = (string) $this->postJson('/api/customer/orders', [
            'items' => array_column(array_merge(...array_column($cart, 'items')), 'id'),
            'addressId' => $address->id,
        ])->assertCreated()->json('data.orderId');
        $suborder = fn (Shop $shop): string => (string) DB::table('suborders')->where('order_id', $this->order)
            ->where('shop_id', $shop->id)->value('id');
        $this->own = $suborder($first);
        $this->other = $suborder($second);

        $this->actingAs($this->seller);
    }

    public function test_shop_only_lists_and_reads_its_part_of_a_multi_shop_order(): void
    {
        $list = $this->getJson('/api/shop-owner/orders?status=PENDING')->assertOk()
            ->assertJsonPath('data.total', 1)->assertJsonPath('data.data.0.id', $this->own);
        $code = $list->json('data.data.0.code');
        $this->assertSame(DB::table('suborders')->where('id', $this->own)->value('order_code'), $code);

        $this->getJson('/api/shop-owner/orders?search='.rawurlencode($code))->assertOk()->assertJsonPath('data.total', 1);
        $this->getJson('/api/shop-owner/orders?search='.DB::table('orders')->where('id', $this->order)->value('order_code'))
            ->assertOk()->assertJsonPath('data.total', 1);
        $this->getJson('/api/shop-owner/orders?search=nonexistent')->assertOk()->assertJsonPath('data.total', 0);
        $this->getJson('/api/shop-owner/orders?status=SHIPPING')->assertOk()->assertJsonPath('data.total', 0);
        $this->getJson('/api/shop-owner/orders?status[]=PENDING')->assertUnprocessable();

        $this->getJson("/api/shop-owner/orders/$this->own")->assertOk()
            ->assertJsonCount(1, 'data.items')->assertJsonPath('data.items.0.name', 'Ly gốm')
            ->assertJsonPath('data.total', '200000.00')->assertJsonPath('data.recipient', 'Lê Minh Anh');
        $this->getJson("/api/shop-owner/orders/$this->other")->assertNotFound();
        $this->change($this->other, 'CONFIRMED')->assertNotFound();

        $this->get('/shop-owner/orders')->assertInertia(fn (Assert $page) => $page
            ->component('shop-owner/orders')->has('orders.data', 1));
        $this->get("/shop-owner/orders/$this->own")->assertInertia(fn (Assert $page) => $page
            ->component('shop-owner/order')->where('order.id', $this->own));
        $this->get("/shop-owner/orders/$this->other")->assertNotFound();
    }

    public function test_valid_transitions_record_the_actor_and_notify_the_buyer_without_touching_stock(): void
    {
        $this->change($this->own, 'SHIPPING')->assertUnprocessable();
        $this->change($this->own, 'CONFIRMED')->assertOk()
            ->assertJsonPath('data.nextStatus', 'SHIPPING')
            ->assertJsonPath('data.history.1.actor', $this->seller->name);
        $this->change($this->own, 'CONFIRMED')->assertUnprocessable();
        $this->change($this->own, 'DELIVERED')->assertUnprocessable();
        $this->change($this->own, 'CANCELLED')->assertUnprocessable();

        $this->change($this->own, 'SHIPPING')->assertOk()
            ->assertJsonPath('data.nextStatus', null)
            ->assertJsonPath('data.status', 'SHIPPING');
        $this->change($this->own, 'SHIPPING')->assertUnprocessable();

        $this->assertDatabaseHas('orderstatushistories', [
            'suborder_id' => $this->own, 'old_status' => 'CONFIRMED', 'new_status' => 'SHIPPING', 'changed_by' => $this->seller->id,
        ]);
        $this->assertDatabaseCount('orderstatushistories', 4);
        $this->assertSame(2, DB::table('notifications')->where('user_id', $this->buyer->id)
            ->where('reference_type', 'SUBORDER')->where('reference_id', $this->own)->count());
        $this->assertDatabaseHas('suborders', ['id' => $this->other, 'status' => 'PENDING']);
        $this->assertDatabaseHas('inventories', ['variant_id' => $this->variant, 'quantity' => 10, 'reserved_quantity' => 2, 'sold_quantity' => 0]);

        $this->actingAs($this->buyer)->get('/account/orders')->assertInertia(fn (Assert $page) => $page
            ->has('updates', 2)->where('updates.0.orderId', $this->own));
        $this->postJson("/api/customer/orders/sub-orders/$this->own/confirm-received")->assertOk()
            ->assertJsonPath('data.paymentStatus', 'PENDING');
        $this->assertDatabaseHas('suborders', ['id' => $this->own, 'status' => 'DELIVERED']);
        $this->assertDatabaseHas('inventories', ['variant_id' => $this->variant, 'quantity' => 8, 'reserved_quantity' => 0, 'sold_quantity' => 2]);
        $this->actingAs($this->customer())->get('/account/orders')->assertInertia(fn (Assert $page) => $page->has('updates', 0));
    }

    public function test_product_images_and_options_are_available_for_new_and_legacy_order_lines(): void
    {
        $url = "/api/shop-owner/orders/$this->own";
        DB::table('product_option_values')->where('id', $this->color)->update(['value' => 'Xanh']);

        $this->getJson($url)->assertOk()
            ->assertJsonPath('data.items.0.options', [
                ['name' => 'Màu sắc', 'value' => 'Kem'],
                ['name' => 'Dung tích', 'value' => '250 ml'],
            ])
            ->assertJsonPath('data.items.0.optionsRecordedAtCheckout', true)
            ->assertJsonPath('data.items.0.variantImageUrl', '/product-media/'.$this->variantMedia)
            ->assertJsonPath('data.items.0.productImageUrl', '/product-media/'.$this->productMedia);

        DB::table('orderdetails')->where('suborder_id', $this->own)->update(['variant_options' => null]);
        DB::table('product_variants')->where('id', $this->variant)->update(['primary_media_id' => null]);

        $this->getJson($url)->assertOk()
            ->assertJsonPath('data.items.0.options.0.value', 'Xanh')
            ->assertJsonPath('data.items.0.optionsRecordedAtCheckout', false)
            ->assertJsonPath('data.items.0.variantImageUrl', null)
            ->assertJsonPath('data.items.0.productImageUrl', '/product-media/'.$this->productMedia);

        DB::table('orderdetails')->where('suborder_id', $this->own)->update(['variant_id' => null]);

        $this->getJson($url)->assertOk()
            ->assertJsonPath('data.items.0.name', 'Ly gốm')
            ->assertJsonPath('data.items.0.options', [])
            ->assertJsonPath('data.items.0.productImageUrl', null);
    }

    public function test_customers_and_admins_without_a_shop_role_cannot_use_the_seller_routes(): void
    {
        $this->actingAs($this->buyer)->getJson('/api/shop-owner/orders')->assertForbidden();
        $this->change($this->own, 'CONFIRMED')->assertForbidden();

        $admin = User::factory()->create();
        $admin->assignRole('ADMIN');
        $this->actingAs($admin)->getJson("/api/shop-owner/orders/$this->own")->assertForbidden();
        $this->change($this->own, 'CONFIRMED')->assertForbidden();

        $this->assertDatabaseHas('suborders', ['id' => $this->own, 'status' => 'PENDING']);
        $this->assertDatabaseCount('notifications', 0);
    }

    public function test_only_the_latest_five_updates_in_write_order_are_shown_when_timestamps_match(): void
    {
        $this->freezeSecond(function (): void {
            $sender = app(ModerationNotifications::class);
            // Descending UUIDs make UUID sorting select exactly the wrong five.
            Str::createUuidsUsingSequence(array_map(
                fn (int $value) => Uuid::fromString(sprintf('00000000-0000-4000-8000-%012d', $value)),
                range(6, 1),
            ));
            try {
                foreach (range(1, 6) as $update) {
                    $sender->send($this->buyer->id, 'ORDER', $this->order, "Cập nhật $update", 'Đã xử lý đơn.');
                }
            } finally {
                Str::createUuidsNormally();
            }
        });

        $this->actingAs($this->buyer)->get('/account/orders')->assertInertia(function (Assert $page): void {
            $page->has('updates', 5);
            foreach (range(6, 2) as $index => $update) {
                $page->where("updates.$index.title", "Cập nhật $update");
            }
        });
    }

    private function change(string $suborder, string $status): TestResponse
    {
        return $this->patchJson("/api/shop-owner/orders/$suborder/status", ['status' => $status]);
    }

    public function test_product_reductions_use_the_original_price_at_checkout_and_do_not_duplicate_voucher_discounts(): void
    {
        $shop = $this->seller->shop()->sole();
        DB::table('product_variants')->where('id', $this->variant)->update(['compare_price' => '125000.00']);
        $plate = $this->sellable($shop, 'dia', '80000', product: ['name' => 'Đĩa gốm']);
        $this->coupon($shop, 'GIAM10K');
        $this->addToCart($this->buyer, $this->variant, 2)->assertCreated();
        $cart = $this->addToCart($this->buyer, $plate)->assertCreated()->json('data.shops');
        $order = $this->postJson('/api/customer/orders', [
            'items' => array_column($cart[0]['items'], 'id'),
            'addressId' => $this->buyer->addresses()->sole()->id,
            'coupons' => [$shop->id => 'GIAM10K'],
        ])->assertCreated()->assertJsonPath('data.total', '270000.00')->json('data.orderId');
        $suborder = DB::table('suborders')->where('order_id', $order)->value('id');

        DB::table('product_variants')->where('id', $this->variant)->update(['compare_price' => '200000.00']);

        $data = $this->actingAs($this->seller)->getJson("/api/shop-owner/orders/$suborder")->assertOk()
            ->assertJsonPath('data.originalSubtotal', '330000.00')
            ->assertJsonPath('data.productDiscount', '50000.00')
            ->assertJsonPath('data.subtotal', '280000.00')
            ->assertJsonPath('data.discount', '10000.00')
            ->assertJsonPath('data.total', '270000.00')
            ->assertJsonCount(2, 'data.items')->json('data.items');
        $items = array_column($data, null, 'name');
        $this->assertSame(['125000.00', '100000.00', '50000.00'], [
            $items['Ly gốm']['originalPrice'], $items['Ly gốm']['price'], $items['Ly gốm']['productDiscount'],
        ]);
        $this->assertNull($items['Đĩa gốm']['originalPrice']);
        $this->assertSame('0.00', $items['Đĩa gốm']['productDiscount']);
        $this->assertSame('200000.00', $items['Ly gốm']['subtotal']);
        $this->assertSame('80000.00', $items['Đĩa gốm']['subtotal']);
        $this->assertSame('270000.00', number_format(array_sum(array_column($items, 'total')), 2, '.', ''));
    }
}
