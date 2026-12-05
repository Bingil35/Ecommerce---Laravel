<?php

namespace Database\Seeders;

use App\Models\Role;
use Illuminate\Database\Seeder;

/**
 * Tạo 3 vai trò của hệ thống. Chạy lại nhiều lần không tạo bản ghi trùng.
 */
class RoleSeeder extends Seeder
{
    public const ROLES = ['CUSTOMER', 'SHOP_OWNER', 'ADMIN'];

    public function run(): void
    {
        foreach (self::ROLES as $name) {
            Role::firstOrCreate(['name' => $name]);
        }
    }
}
