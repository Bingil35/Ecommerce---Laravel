<?php

namespace App\Services\Points;

use App\Models\User;
use App\Services\Vouchers\VoucherMoney as Money;
use Illuminate\Validation\ValidationException;

class PointRedemption
{
    /**
     * @param  list<string>  $totals  Merchandise totals after shop vouchers.
     * @return list<array{pointsUsed: int, pointsDiscount: string, total: string, pointsPolicy: array<string, int>}>
     */
    public function allocate(User $user, array $totals, int $points): array
    {
        $policy = [
            'earn_vnd_per_point' => (int) config('kala.earn_vnd_per_point'),
            'review_points' => (int) config('kala.review_points'),
            'redeem_vnd_per_point' => (int) config('kala.redeem_vnd_per_point'),
            'max_discount_percent' => (int) config('kala.max_discount_percent'),
            'policy_version' => (int) config('kala.policy_version'),
        ];
        $unit = $policy['redeem_vnd_per_point'] * 100;
        $caps = array_map(fn (string $total) => intdiv(intdiv(Money::cents($total) * $policy['max_discount_percent'], 100), $unit), $totals);
        if ($points < 0 || $points > max(0, app(KalaPoints::class)->balance($user->id)) || $points > array_sum($caps)) {
            throw ValidationException::withMessages(['points' => 'Xu vượt số dư hoặc hạn mức 20% tiền hàng sau voucher.']);
        }
        $result = [];
        foreach ($totals as $index => $total) {
            $used = min($points, $caps[$index]);
            $points -= $used;
            $result[] = ['pointsUsed' => $used, 'pointsDiscount' => Money::decimal($used * $unit),
                'total' => Money::decimal(Money::cents($total) - $used * $unit), 'pointsPolicy' => $policy];
        }

        return $result;
    }
}
