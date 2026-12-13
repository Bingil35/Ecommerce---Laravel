<?php

namespace Tests\Feature\Database;

use App\Models\Role;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Database\Seeders\RoleSeeder;
use Database\Seeders\StorefrontDemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class SeederTest extends TestCase
{
    use RefreshDatabase;

    public function test_role_seeder_creates_the_three_roles_and_is_idempotent(): void
    {
        $this->seed(RoleSeeder::class);
        $this->seed(RoleSeeder::class);

        $this->assertEqualsCanonicalizing(
            ['CUSTOMER', 'SHOP_OWNER', 'ADMIN'],
            Role::pluck('name')->all(),
        );
    }

    public function test_database_seeder_can_run_twice_without_duplicates(): void
    {
        $this->seed(DatabaseSeeder::class);
        $this->seed(DatabaseSeeder::class);

        $this->assertSame(3, Role::count());
        $this->assertSame(1, User::where('email', 'test@example.com')->count());
        $this->assertSame(
            ['CUSTOMER'],
            User::where('email', 'test@example.com')->first()->roles()->pluck('name')->all(),
        );
    }

    public function test_database_seeder_adds_storefront_demo_only_on_local(): void
    {
        Storage::fake('public');
        $this->seed(DatabaseSeeder::class);
        $this->assertSame(0, DB::table('products')->count());

        $this->app->detectEnvironment(fn () => 'local');
        $this->seed(DatabaseSeeder::class);
        $this->assertSame(6, DB::table('products')->count());
        $this->assertSame(1, User::where('email', StorefrontDemoSeeder::OWNER_EMAIL)->count());
    }

    public function test_storefront_demo_seeder_fills_the_home_page_and_can_run_twice(): void
    {
        Storage::fake('public');
        $this->seed(StorefrontDemoSeeder::class);
        $this->seed(StorefrontDemoSeeder::class);

        $this->assertSame(1, User::where('email', StorefrontDemoSeeder::OWNER_EMAIL)->count());
        $this->assertSame(['SHOP_OWNER'], User::where('email', StorefrontDemoSeeder::OWNER_EMAIL)->first()->roles()->pluck('name')->all());
        $this->assertSame([1, 9, 6, 6], [
            DB::table('systembanners')->count(), DB::table('categories')->count(),
            DB::table('products')->count(), DB::table('product_variants')->count(),
        ]);
        Storage::disk('public')->assertExists(['demo/banner-tu-hao-trong-tim.png', 'demo/category-dien-tu.png']);

        $home = $this->getJson('/api/public/home')->assertOk();
        $this->assertSame(['Học Tập', 'Mỹ Phẩm', 'Điện tử'], array_column($home->json('data.categories'), 'name'));
        $home->assertJsonCount(1, 'data.banners')->assertJsonCount(6, 'data.featuredProducts')
            ->assertJsonPath('data.banners.0.imageUrl', '/storage/demo/banner-tu-hao-trong-tim.png')
            ->assertJsonPath('data.featuredProducts.0.name', 'Samsung Galaxy A56 5G')
            ->assertJsonPath('data.featuredProducts.0.price', '500000.00')
            ->assertJsonPath('data.featuredProducts.0.comparePrice', '600000.00')
            ->assertJsonPath('data.featuredProducts.0.ratingCount', 156)
            ->assertJsonPath('data.featuredProducts.0.availableStock', 100)
            ->assertJsonPath('data.featuredProducts.5.availableStock', 200)
            ->assertJsonPath('data.categories.2.children.0.name', 'Điện thoại')
            ->assertJsonPath('data.featuredProducts.0.category.slug', 'dien-thoai');

        $this->getJson('/api/public/products?category=dien-tu')->assertOk()->assertJsonPath('data.pagination.total', 3);
        $this->getJson('/api/public/products?category=laptop')->assertOk()->assertJsonPath('data.pagination.total', 1);
    }
}
