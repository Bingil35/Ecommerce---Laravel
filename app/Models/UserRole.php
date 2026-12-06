<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Relations\Pivot;

/**
 * Bản ghi gán vai trò cho người dùng (bảng user_roles, khóa chính UUID).
 *
 * Quan hệ User::roles() và Role::users() dùng pivot này, nên mọi thao tác
 * attach / sync / assignRole đều tự sinh id UUID.
 */
class UserRole extends Pivot
{
    use HasUuids;

    protected $table = 'user_roles';
}
