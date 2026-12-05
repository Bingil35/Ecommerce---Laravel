<?php

namespace Database\Factories;

use App\Enums\ShopStatus;
use App\Models\Shop;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<Shop>
 */
class ShopFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $name = fake()->unique()->company();
        $province = fake()->randomElement(['Hà Nội', 'TP. Hồ Chí Minh', 'Đà Nẵng']);
        $ward = 'Phường '.fake()->numberBetween(1, 20);
        $detail = fake()->streetAddress();

        return [
            'owner_user_id' => User::factory(),
            'shop_name' => $name,
            'slug' => Str::slug($name).'-'.Str::lower(Str::random(6)),
            'phone' => '0'.fake()->numerify('#########'),
            'email' => fake()->unique()->safeEmail(),
            'address' => "{$detail}, {$ward}, {$province}",
            'address_province' => $province,
            'address_ward' => $ward,
            'address_detail' => $detail,
            'status' => ShopStatus::Pending,
        ];
    }

    /**
     * Cửa hàng đã được duyệt.
     */
    public function active(): static
    {
        return $this->state(fn (array $attributes) => [
            'status' => ShopStatus::Active,
        ]);
    }

    /**
     * Hồ sơ đăng ký bị admin từ chối.
     */
    public function rejected(): static
    {
        return $this->state(fn (array $attributes) => [
            'status' => ShopStatus::Rejected,
        ]);
    }

    /**
     * Cửa hàng đã đóng.
     */
    public function closed(): static
    {
        return $this->state(fn (array $attributes) => [
            'status' => ShopStatus::Closed,
        ]);
    }
}
