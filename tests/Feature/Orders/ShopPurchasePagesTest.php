<?php

namespace Tests\Feature\Orders;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use stdClass;
use Tests\Feature\Cart\Concerns\BuildsCart;
use Tests\TestCase;

class ShopPurchasePagesTest extends TestCase
{
    use BuildsCart, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
    }

    public function test_two_shops_have_distinct_codes_and_buyer_details_never_include_the_other_shop(): void
    {
        [$buyer, $parent, $shops] = $this->purchase();
        $parentCode = DB::table('orders')->where('id', $parent)->value('order_code');
        $this->assertNotSame($shops[0]->order_code, $shops[1]->order_code);
        foreach ($shops as $index => $shop) {
            $this->assertMatchesRegularExpression('/\ADH\d{6}-[A-Z0-9]{6}\z/', $shop->order_code);
            $this->assertNotSame($parentCode, $shop->order_code);
            $this->actingAs($buyer)->get('/account/orders/'.$shop->id)->assertOk()->assertInertia(fn (Assert $page) => $page
                ->component('storefront/order')->where('order.id', $shop->id)->where('order.order_code', $shop->order_code)
                ->where('order.shop_name', 'Shop '.($index + 1))->has('order.lines', 1)
                ->where('order.lines.0.product_name', 'Sản phẩm shop '.($index + 1))->missing('order.suborders'));
        }
        $this->get('/account/orders')->assertOk()->assertInertia(fn (Assert $page) => $page
            ->has('orders.data', 2)->where('orders.data', fn ($items) => $items->pluck('order_code')->sort()->values()->all()
                === collect($shops)->pluck('order_code')->sort()->values()->all()));
        $this->get('/account/orders/'.$parent)->assertRedirect('/account/orders');
        $this->get('/orders/'.$shops[0]->id)->assertRedirect('/account/orders/'.$shops[0]->id);
        $this->actingAs($this->customer())->get('/account/orders/'.$shops[0]->id)->assertNotFound();
        $this->get('/account/orders/'.$parent)->assertNotFound();
        $this->get('/orders/'.$shops[0]->id)->assertNotFound();
    }

    public function test_cancelling_one_shop_keeps_the_other_shop_and_its_reserved_stock(): void
    {
        [$buyer, $parent, $shops, $variants] = $this->purchase();
        $this->actingAs($buyer)->postJson('/api/customer/orders/sub-orders/'.$shops[0]->id.'/cancel', ['reason' => 'Không còn nhu cầu mua sản phẩm.'])
            ->assertOk();
        $this->assertDatabaseHas('suborders', ['id' => $shops[0]->id, 'status' => 'CANCELLED', 'order_code' => $shops[0]->order_code]);
        $this->assertDatabaseHas('suborders', ['id' => $shops[1]->id, 'status' => 'PENDING', 'order_code' => $shops[1]->order_code]);
        $this->assertDatabaseHas('inventories', ['variant_id' => $variants[0], 'reserved_quantity' => 0]);
        $this->assertDatabaseHas('inventories', ['variant_id' => $variants[1], 'reserved_quantity' => 1]);
        $this->assertDatabaseHas('orders', ['id' => $parent, 'total_amount' => 200000]);
        $this->get('/account/orders/'.$shops[1]->id)->assertOk()->assertInertia(fn (Assert $page) => $page
            ->where('order.status', 'PENDING')->where('order.order_code', $shops[1]->order_code));
    }

    public function test_checkout_receipt_contains_each_shop_code_and_id(): void
    {
        [$buyer, $parent, $shops] = $this->purchase();
        $this->actingAs($buyer)->get('/orders/'.$parent.'/placed')->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('storefront/order-placed')->has('order.suborders', 2)
            ->where('order.suborders.0.id', $shops[0]->id)->where('order.suborders.0.orderCode', $shops[0]->order_code)
            ->where('order.suborders.1.id', $shops[1]->id)->where('order.suborders.1.orderCode', $shops[1]->order_code));
    }

    /** @return array{User, string, list<stdClass>, list<string>} */
    private function purchase(): array
    {
        $buyer = $this->customer();
        $shopIds = [];
        $variants = [];
        foreach ([100000, 200000] as $index => $price) {
            $shop = $this->openShop(['shop_name' => 'Shop '.($index + 1)]);
            $shopIds[] = $shop->id;
            $variants[] = $variant = $this->sellable($shop, 'split-'.($index + 1), (string) $price,
                product: ['name' => 'Sản phẩm shop '.($index + 1)]);
            $cart = $this->addToCart($buyer, $variant)->assertCreated()->json('data');
        }
        $address = $this->insertRow('useraddresses', ['user_id' => $buyer->id, 'recipient_name' => 'Khách', 'recipient_phone' => '0901234567',
            'province_city' => 'Hà Nội', 'ward' => 'Phường Test', 'address_detail' => '123 Đường Test']);
        $parent = $this->postJson('/api/customer/orders', ['items' => collect($cart['shops'])->flatMap(fn ($group) => $group['items'])->pluck('id')->all(),
            'addressId' => $address])->assertCreated()->json('data.orderId');
        $shops = array_map(fn ($shop) => DB::table('suborders')->where('order_id', $parent)->where('shop_id', $shop)->first(), $shopIds);

        return [$buyer, $parent, $shops, $variants];
    }
}
