<?php

namespace App\Policies;

use App\Models\Shop;
use App\Models\User;

class ShopPolicy
{
    public function view(User $user, Shop $shop): bool
    {
        return $shop->owner_user_id === $user->id && $user->hasRole('SHOP_OWNER');
    }

    public function update(User $user, Shop $shop): bool
    {
        return $shop->owner_user_id === $user->id && $user->hasRole('SHOP_OWNER');
    }

    public function delete(User $user, Shop $shop): bool
    {
        return $shop->owner_user_id === $user->id && $user->hasRole('SHOP_OWNER');
    }
}
