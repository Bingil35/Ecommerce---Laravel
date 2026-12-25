<?php

namespace App\Services\Orders;

use App\Models\User;
use App\Services\FlashSales\FlashSales;
use stdClass;

class OrderPricing
{
    /** @return array{price: string, offerId: string|null} */
    public function line(User $buyer, stdClass $variant, int $quantity): array
    {
        return app(FlashSales::class)->price($buyer, $variant, $quantity);
    }

    /** @param array<string, mixed> $line */
    public function reserve(User $buyer, string $lineId, array $line): void
    {
        app(FlashSales::class)->reserve($buyer, $lineId, $line);
    }
}
