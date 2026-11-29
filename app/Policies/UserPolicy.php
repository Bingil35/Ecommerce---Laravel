<?php

namespace App\Policies;

use App\Models\User;

class UserPolicy
{
    public function view(User $user, User $target): bool
    {
        return $user->is($target);
    }

    public function update(User $user, User $target): bool
    {
        return $user->is($target);
    }
}
