<?php

namespace App\Services\Orders;

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class OrderCode
{
    public static function generate(?string $createdAt = null): string
    {
        $date = $createdAt === null ? now() : Carbon::parse($createdAt);
        do {
            $code = 'DH'.$date->format('ymd').'-'.Str::upper(Str::random(6));
        } while (DB::table('orders')->where('order_code', $code)->exists());

        return $code;
    }
}
