<?php

namespace Tests\Feature\Database;

use App\Models\Role;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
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
}
