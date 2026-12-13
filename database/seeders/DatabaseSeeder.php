<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    use WithoutModelEvents;

    /**
     * Seed the application's database.
     *
     * Idempotent: chạy `db:seed` nhiều lần không lỗi và không tạo dữ liệu trùng.
     */
    public function run(): void
    {
        $this->call(RoleSeeder::class);

        $user = User::where('email', 'test@example.com')->first()
            ?? User::factory()->create([
                'name' => 'Test User',
                'email' => 'test@example.com',
            ]);

        $user->assignRole('CUSTOMER');

        // Dữ liệu mẫu trang chủ chỉ cho máy dev.
        if (app()->isLocal()) {
            $this->call(StorefrontDemoSeeder::class);
        }
    }
}
