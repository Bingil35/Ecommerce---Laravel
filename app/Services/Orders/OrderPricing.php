<?php

namespace App\Services\Orders;

use App\Models\User;
use stdClass;

class OrderPricing
{
    /** @return array{price: string, offerId: string|null} */
    public function line(User $buyer, stdClass $variant, int $quantity): array
    {
        return ['price' => (string) $variant->price, 'offerId' => null];
    }

    /** @param array<string, mixed> $line */
    public function reserve(User $buyer, string $lineId, array $line): void {}
}
