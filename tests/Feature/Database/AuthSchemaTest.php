<?php

namespace Tests\Feature\Database;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class AuthSchemaTest extends TestCase
{
    use RefreshDatabase;

    public function test_auth_tables_match_the_schema_keys_and_indexes(): void
    {
        $this->assertTrue(Schema::hasIndex('users', ['status']));
        $this->assertTrue(Schema::hasColumn('users', 'last_login_at'));
        $this->assertFalse(Schema::hasColumn('users', 'role'));
        $this->assertTrue(Schema::hasIndex('user_roles', ['id'], 'primary'));
        $this->assertTrue(Schema::hasIndex('user_roles', ['user_id', 'role_id'], 'unique'));
    }
}
