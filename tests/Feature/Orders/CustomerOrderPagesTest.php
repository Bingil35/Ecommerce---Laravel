<?php

namespace Tests\Feature\Orders;

use App\Models\User;
use App\Services\Cart\CustomerCart;
use App\Services\Orders\Checkout;
use App\Services\Orders\OrderLifecycle;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Feature\Cart\Concerns\BuildsCart;
use Tests\TestCase;

class CustomerOrderPagesTest extends TestCase
{
    use BuildsCart, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
    }

    public function test_customer_pages_are_separate_from_management(): void
    {
        [$buyer, $suborder] = $this->purchase();
        $parent = DB::table('suborders')->where('id', $suborder)->value('order_id');
        $this->actingAs($buyer)->get('/orders')->assertRedirect('/account/orders');
        $this->get('/account/orders')->assertOk()->assertInertia(fn (Assert $page) => $page->component('storefront/orders'));
        $this->get('/orders/'.$suborder)->assertRedirect('/account/orders/'.$suborder);
        $this->get('/account/orders/'.$parent)->assertRedirect('/account/orders/'.$suborder);
        $this->get('/account/orders/'.$suborder)->assertOk()->assertInertia(fn (Assert $page) => $page->component('storefront/order')->where('order.id', $suborder));
        $this->get('/manage/orders')->assertForbidden();
        $admin = User::factory()->create();
        $admin->assignRole('ADMIN');
        $this->actingAs($admin)->get('/manage/orders')->assertOk()->assertInertia(fn (Assert $page) => $page->component('orders/index')->where('management', true));
    }

    public function test_detail_keeps_the_purchased_name_price_address_and_real_history(): void
    {
        [$buyer, $suborder, $product, $variant, $line] = $this->purchase();
        $original = DB::table('orderdetails')->where('id', $line)->first();
        $code = DB::table('suborders')->where('id', $suborder)->value('order_code');
        DB::table('products')->where('id', $product)->update(['name' => 'Changed after purchase']);
        DB::table('product_variants')->where('id', $variant)->update(['price' => '999999.00']);
        DB::table('useraddresses')->where('user_id', $buyer->id)->update(['address_detail' => 'New address']);
        $admin = User::factory()->create();
        $admin->assignRole('ADMIN');
        app(OrderLifecycle::class)->transition($admin, $suborder, 'CONFIRMED');
        $this->actingAs($buyer)->getJson('/api/customer/purchases/'.$suborder)->assertOk()
            ->assertJsonPath('data.status', 'CONFIRMED')
            ->assertJsonPath('data.order_code', $code)
            ->assertJsonPath('data.lines.0.product_name', $original->product_name)
            ->assertJsonPath('data.lines.0.unit_price', '100000')
            ->assertJsonPath('data.address.address_detail', '123 Đường Test')
            ->assertJsonPath('data.address.recipient_phone', '0901234567')
            ->assertJsonPath('data.history.0.to_status', 'PENDING')
            ->assertJsonPath('data.history.1.to_status', 'CONFIRMED')
            ->assertJsonPath('data.shipping_fee', '0.00')
            ->assertJsonMissingPath('data.points_policy');
    }

    public function test_legacy_history_without_a_timestamp_remains_accessible(): void
    {
        [$buyer, $suborder] = $this->purchase();
        DB::table('orderstatushistories')->where('suborder_id', $suborder)->update(['created_at' => null]);
        $this->actingAs($buyer)->getJson('/api/customer/purchases/'.$suborder)->assertOk()
            ->assertJsonPath('data.history.0.to_status', 'PENDING')
            ->assertJsonPath('data.history.0.created_at', null);
    }

    public function test_other_customers_and_admin_customer_endpoint_cannot_read_someone_elses_order(): void
    {
        [, $suborder] = $this->purchase();
        foreach (['CUSTOMER', 'ADMIN'] as $role) {
            $stranger = User::factory()->create();
            $stranger->assignRole($role);
            $this->actingAs($stranger)->get('/orders/'.$suborder)->assertNotFound();
            $this->getJson('/api/customer/purchases/'.$suborder)->assertNotFound();
            $this->getJson('/api/customer/purchases')->assertOk()->assertJsonCount(0, 'data.data');
        }
    }

    public function test_order_images_remain_private_and_available_after_product_is_hidden(): void
    {
        Storage::fake('local');
        [$buyer, $suborder, $product, , $line] = $this->purchase();
        $path = 'order-tests/cover.png';
        Storage::disk('local')->put($path, base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+aMVkAAAAASUVORK5CYII='));
        $media = $this->insertRow('product_media', ['product_id' => $product, 'path' => $path, 'media_type' => 'image', 'is_cover' => true, 'sort_order' => 0, 'created_at' => now()]);
        DB::table('products')->where('id', $product)->update(['status' => 'INACTIVE']);
        $url = '/orders/'.$suborder.'/items/'.$line.'/image';
        $this->actingAs($buyer)->getJson('/api/customer/purchases/'.$suborder)->assertOk()
            ->assertJsonPath('data.lines.0.thumbnail_url', $url)->assertJsonPath('data.lines.0.product_slug', null);
        $this->get($url)->assertOk()->assertHeader('Cache-Control', 'no-store, private');
        $this->get('/product-media/'.$media)->assertNotFound();
        $this->actingAs($this->customer())->get($url)->assertNotFound();
        $this->actingAs($buyer)->get('/orders/'.$suborder.'/items/'.Str::uuid().'/image')->assertNotFound();
        Storage::disk('local')->delete($path);
        $this->get($url)->assertNotFound();
    }

    public function test_status_filter_and_management_scopes_do_not_expose_other_orders(): void
    {
        [$buyer, $pending] = $this->purchase();
        [, $cancelled] = $this->purchase($buyer);
        app(OrderLifecycle::class)->transition($buyer, $cancelled, 'CANCELLED');
        $this->purchase();
        $this->actingAs($buyer)->getJson('/api/customer/purchases?status=PENDING')->assertOk()->assertJsonCount(1, 'data.data')->assertJsonPath('data.data.0.id', $pending);
        $this->getJson('/api/customer/purchases?status=CANCELLED')->assertOk()->assertJsonCount(1, 'data.data')->assertJsonPath('data.data.0.id', $cancelled);
        $this->getJson('/api/customer/purchases?status=INVALID')->assertUnprocessable();
        $this->getJson('/api/manage/orders')->assertForbidden();
        $owner = User::factory()->create();
        $owner->assignRole('SHOP_OWNER');
        $this->actingAs($owner)->getJson('/api/manage/orders')->assertOk()->assertJsonCount(0, 'data.data');
        $this->getJson('/api/customer/purchases/'.$pending)->assertForbidden();
    }

    public function test_order_details_require_an_active_verified_login(): void
    {
        [, $suborder, , , $line] = $this->purchase();
        auth()->forgetGuards();
        $this->getJson('/api/customer/purchases/'.$suborder)->assertUnauthorized();
        $this->get('/orders/'.$suborder)->assertRedirect(route('login'));
        $this->get('/orders/'.$suborder.'/items/'.$line.'/image')->assertRedirect(route('login'));
        $buyer = User::factory()->unverified()->create();
        $buyer->assignRole('CUSTOMER');
        $this->actingAs($buyer)->getJson('/api/customer/purchases/'.$suborder)->assertForbidden();
        $buyer->forceFill(['email_verified_at' => now(), 'status' => 'SUSPENDED'])->save();
        $this->getJson('/api/customer/purchases/'.$suborder)->assertForbidden();
    }

    /** @return array{User, string, string, string, string} */
    private function purchase(?User $buyer = null): array
    {
        $buyer ??= $this->customer();
        $variant = $this->sellable($this->openShop(), 'order-'.Str::uuid());
        $product = DB::table('product_variants')->where('id', $variant)->value('product_id');
        $cart = app(CustomerCart::class)->add($buyer, $variant, 1);
        $address = $this->insertRow('useraddresses', ['user_id' => $buyer->id, 'recipient_name' => 'Khách Test',
            'recipient_phone' => '0901234567', 'province_city' => 'Hồ Chí Minh', 'ward' => 'Phường Test', 'address_detail' => '123 Đường Test']);
        $quote = app(Checkout::class)->quote($buyer, ['addressId' => $address, 'itemIds' => array_column($cart['shops'][0]['items'], 'id')]);
        $order = app(Checkout::class)->place($buyer, $quote['quoteId'], 'order-test-'.Str::uuid());
        $suborder = DB::table('suborders')->where('order_id', $order['orderId'])->value('id');
        $line = DB::table('orderdetails')->where('suborder_id', $suborder)->value('id');

        return [$buyer, $suborder, $product, $variant, $line];
    }
}
