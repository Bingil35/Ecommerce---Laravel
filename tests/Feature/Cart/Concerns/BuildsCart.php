<?php

namespace Tests\Feature\Cart\Concerns;

use App\Models\Coupon;
use App\Models\Shop;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Tests\Feature\Public\Concerns\BuildsPublicCatalog;

/**
 * Dữ liệu cho test giỏ hàng: dùng lại helper catalog công khai, thêm khách hàng, biến thể có tồn và voucher.
 */
trait BuildsCart
{
    use BuildsPublicCatalog;

    protected function customer(): User
    {
        $user = User::factory()->create();
        $user->assignRole('CUSTOMER');

        return $user;
    }

    /**
     * Sản phẩm đang bán có một biến thể với giá và tồn cho trước; trả id biến thể.
     *
     * @param  array<string, mixed>  $product  cột của products
     * @param  array<string, mixed>  $variant  cột của product_variants
     */
    protected function sellable(Shop $shop, string $slug, string $price = '100000.00', int $stock = 10, int $reserved = 0, array $product = [], array $variant = []): string
    {
        $id = $this->product($shop, $slug, $product, [['price' => $price, ...$variant]]);
        $this->stock($id, [[$stock, $reserved]]);

        return (string) DB::table('product_variants')->where('product_id', $id)->value('id');
    }

    /** @param array<string, mixed> $attributes */
    protected function coupon(Shop $shop, string $code, array $attributes = []): Coupon
    {
        $coupon = new Coupon;
        $coupon->forceFill([
            'shop_id' => $shop->id, 'scope' => 'SHOP', 'code' => $code, 'discount_type' => 'FIXED',
            'discount_value' => 10000, 'status' => 'ACTIVE', 'revision' => 1, ...$attributes,
        ])->save();

        return $coupon;
    }

    protected function addToCart(User $user, string $variant, int $quantity = 1): TestResponse
    {
        return $this->actingAs($user)->postJson('/api/customer/cart/items', ['variantId' => $variant, 'quantity' => $quantity]);
    }
}
