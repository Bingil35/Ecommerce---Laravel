<?php

namespace Tests\Feature\Reviews\Concerns;

use App\Models\Shop;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Feature\Cart\Concerns\BuildsCart;

/**
 * Dữ liệu cho test đánh giá: chủ shop, khách có tên cố định (để kiểm tra che tên) và đơn đã giao.
 */
trait BuildsReviews
{
    use BuildsCart;

    protected function seller(): User
    {
        $user = User::factory()->create(['name' => 'Chủ Shop']);
        $user->assignRole('SHOP_OWNER');

        return $user;
    }

    protected function shopOf(User $owner, string $name = 'Shop Gốm'): Shop
    {
        return $this->openShop(['owner_user_id' => $owner->id, 'shop_name' => $name]);
    }

    protected function buyer(string $name = 'Nguyễn Văn An'): User
    {
        $user = User::factory()->create(['name' => $name]);
        $user->assignRole('CUSTOMER');

        return $user;
    }

    /** Khách mua biến thể qua checkout thật rồi đơn được giao; trả mã đơn con. */
    protected function deliveredPurchase(User $buyer, string $variant, int $quantity = 1, string $status = 'DELIVERED'): string
    {
        $item = collect($this->addToCart($buyer, $variant, $quantity)->assertCreated()->json('data.shops'))
            ->flatMap(fn (array $shop) => $shop['items'])->firstWhere('variantId', $variant)['id'];
        $address = $buyer->addresses()->value('id') ?? $buyer->addresses()->forceCreate([
            'recipient_name' => $buyer->name, 'recipient_phone' => '0912345678', 'province_city' => 'Hà Nội',
            'ward' => 'Phường Hoàn Kiếm', 'address_detail' => 'Số 1', 'is_default' => true,
        ])->id;
        $order = $this->actingAs($buyer)->postJson('/api/customer/orders', ['items' => [$item], 'addressId' => $address])
            ->assertCreated()->json('data.orderId');
        $suborder = (string) DB::table('suborders')->where('order_id', $order)->value('id');
        DB::table('suborders')->where('id', $suborder)->update(['status' => $status]);

        return $suborder;
    }

    /** Gắn phân loại (Màu, Size) cho biến thể, để đơn lưu phân loại lúc đặt. */
    protected function withOptions(string $variant, string $color, string $size): void
    {
        $product = (string) DB::table('product_variants')->where('id', $variant)->value('product_id');
        foreach ([['Màu', $color], ['Size', $size]] as $position => [$name, $value]) {
            $option = $this->insertRow('product_options', ['product_id' => $product, 'name' => $name, 'sort_order' => $position]);
            $valueId = $this->insertRow('product_option_values', ['product_option_id' => $option, 'value' => $value]);
            DB::table('variant_option_values')->insert(['variant_id' => $variant, 'option_value_id' => $valueId]);
        }
    }

    /** Đánh giá ghi thẳng vào bảng, dùng cho test danh sách (không cần đi qua đơn hàng). */
    protected function review(string $product, User $author, int $rating, ?string $content = null, ?string $createdAt = null): string
    {
        $id = (string) Str::uuid();
        DB::table('productreviews')->insert([
            'id' => $id, 'rating' => $rating, 'product_id' => $product, 'user_id' => $author->id, 'content' => $content,
            'created_at' => $createdAt ?? now(), 'updated_at' => $createdAt ?? now(),
        ]);

        return $id;
    }

    protected function productOf(string $variant): string
    {
        return (string) DB::table('product_variants')->where('id', $variant)->value('product_id');
    }
}
