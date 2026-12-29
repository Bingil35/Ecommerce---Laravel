<?php

namespace App\Services\Points;

use App\Models\User;
use App\Services\Orders\Checkout;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class DailyCheckIn
{
    public function __construct(private KalaPoints $points) {}

    /** @return array{date: string, timezone: string, serverNow: string, nextClaimAt: string, claimedToday: bool, day: int, reward: int, claimedDays: int, rewards: list<int>} */
    public function status(User $user): array
    {
        return $this->state($user, $this->clock());
    }

    /** @return array{credited: bool, reward: int, balance: int, dailyCheckIn: array{date: string, timezone: string, serverNow: string, nextClaimAt: string, claimedToday: bool, day: int, reward: int, claimedDays: int, rewards: list<int>}} */
    public function claim(User $user): array
    {
        return DB::transaction(function () use ($user): array {
            // The real first write serializes SQLite writers and locks the same user as redemption/checkout.
            Checkout::lockBuyer($user->id);
            abort_unless(User::query()->whereKey($user->id)->where('status', 'ACTIVE')->whereNotNull('email_verified_at')->exists()
                && $user->hasRole('CUSTOMER', 'ADMIN'), 403);
            // Determine the calendar day only after acquiring the writer lock, including requests waiting across midnight.
            $now = $this->clock();
            $state = $this->state($user, $now);
            if ($state['claimedToday']) {
                return ['credited' => false, 'reward' => 0, 'balance' => $this->points->balance($user->id), 'dailyCheckIn' => $state];
            }
            $source = 'daily-check-in:'.$state['date'];
            $this->points->record($user->id, $state['reward'], 'DAILY_CHECK_IN', $source,
                'Điểm danh '.$now->format('d/m/Y').' - ngày '.$state['day'].'/7');
            $transaction = DB::table('kala_transactions as t')->join('kala_accounts as a', 'a.id', '=', 't.account_id')
                ->where('a.user_id', $user->id)->where('t.kind', 'DAILY_CHECK_IN')->where('t.source', $source)->value('t.id');
            DB::table('kala_daily_check_ins')->insert([
                'id' => (string) Str::uuid(), 'user_id' => $user->id, 'claim_date' => $state['date'],
                'day' => $state['day'], 'points' => $state['reward'], 'transaction_id' => $transaction, 'created_at' => $now->utc(),
            ]);

            return ['credited' => true, 'reward' => $state['reward'], 'balance' => $this->points->balance($user->id),
                'dailyCheckIn' => $this->state($user, $now)];
        }, 5);
    }

    private function clock(): CarbonImmutable
    {
        return CarbonImmutable::now(config('kala_check_in.timezone'));
    }

    /** @return array{date: string, timezone: string, serverNow: string, nextClaimAt: string, claimedToday: bool, day: int, reward: int, claimedDays: int, rewards: list<int>} */
    private function state(User $user, CarbonImmutable $now): array
    {
        /** @var list<int> $rewards */
        $rewards = config('kala_check_in.rewards');
        $today = $now->toDateString();
        $last = DB::table('kala_daily_check_ins')->where('user_id', $user->id)->where('claim_date', '<=', $today)
            ->orderByDesc('claim_date')->first();
        $claimed = $last !== null && $last->claim_date === $today;
        $day = $claimed ? (int) $last->day
            : ($last !== null && $last->claim_date === $now->subDay()->toDateString() ? ((int) $last->day % count($rewards)) + 1 : 1);

        return ['date' => $today, 'timezone' => $now->timezoneName, 'serverNow' => $now->utc()->toISOString(),
            'nextClaimAt' => $now->addDay()->startOfDay()->utc()->toISOString(), 'claimedToday' => $claimed,
            'day' => $day, 'reward' => $claimed ? (int) $last->points : $rewards[$day - 1],
            'claimedDays' => $claimed ? $day : $day - 1, 'rewards' => $rewards];
    }
}
