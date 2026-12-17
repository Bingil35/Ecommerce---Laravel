<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Services\Cart\CustomerCart;
use Illuminate\Container\Attributes\CurrentUser;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Trang giỏ hàng (SCRUM-92). Nhận giỏ ban đầu làm props; thay đổi đi qua /api/customer/cart.
 * Dùng giao diện storefront nên luôn sáng như StorefrontController.
 */
class CartPageController extends Controller
{
    public function __invoke(#[CurrentUser] User $user, CustomerCart $cart): Response
    {
        return Inertia::render('storefront/cart', ['cart' => $cart->show($user)])
            ->withViewData(['appearance' => 'light', 'lightOnly' => true]);
    }
}
