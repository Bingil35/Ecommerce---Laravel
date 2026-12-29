<?php

namespace App\Services\Points;

use App\Events\CustomerReviewModerated;
use App\Events\SuborderTransitioned;
use App\Services\Orders\Checkout;
use App\Services\Vouchers\VoucherMoney as Money;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class KalaPoints
{
    public function balance(int $user): int
    {
        return (int) (DB::table('kala_accounts')->where('user_id', $user)->value('balance') ?? 0);
    }

    public function record(int $user, int $delta, string $kind, string $source, string $reference, ?string $reverses = null): void
    {
        if ($delta === 0) {
            return;
        }
        DB::transaction(function () use ($user, $delta, $kind, $source, $reference, $reverses): void {
            Checkout::lockBuyer($user);
            DB::table('kala_accounts')->insertOrIgnore(['id' => (string) Str::uuid(), 'user_id' => $user, 'balance' => 0]);
            $account = DB::table('kala_accounts')->where('user_id', $user)->lockForUpdate()->first();
            abort_if($account === null, 409);
            $previous = DB::table('kala_transactions')->where('account_id', $account->id)->where('kind', $kind)->where('source', $source)->lockForUpdate()->first();
            if ($previous !== null) {
                abort_unless(($kind === 'REVIEW_REWARD' || (int) $previous->delta === $delta) && $previous->reverses_id === $reverses, 409, 'Giao dịch Xu không khớp.');

                return;
            }
            if ($kind === 'REDEEM' && ((int) $account->balance < -$delta || $delta > 0)) {
                throw ValidationException::withMessages(['points' => 'Số dư Kala Xu không đủ.']);
            }
            $balance = (int) $account->balance + $delta;
            DB::table('kala_accounts')->where('id', $account->id)->update(['balance' => $balance]);
            DB::table('kala_transactions')->insert(['id' => (string) Str::uuid(), 'account_id' => $account->id, 'delta' => $delta, 'balance_after' => $balance,
                'kind' => $kind, 'source' => $source, 'reference' => $reference, 'reverses_id' => $reverses, 'created_at' => now()]);
        }, 5);
    }

    public function reverse(int $user, string $kind, string $source): void
    {
        DB::transaction(function () use ($user, $kind, $source): void {
            Checkout::lockBuyer($user);
            $account = DB::table('kala_accounts')->where('user_id', $user)->lockForUpdate()->first();
            if ($account === null) {
                return;
            }
            $original = DB::table('kala_transactions')->where('account_id', $account->id)->where('kind', $kind)->where('source', $source)->lockForUpdate()->first();
            if ($original !== null) {
                $this->record($user, -(int) $original->delta, 'REVERSE_'.$kind, $source, 'Đảo giao dịch '.$original->reference, $original->id);
            }
        }, 5);
    }

    public function order(SuborderTransitioned $event): void
    {
        $sub = DB::table('suborders as s')->join('orders as o', 'o.id', '=', 's.order_id')->where('s.id', $event->suborderId)->first(['s.*', 'o.user_id']);
        if ($sub === null || $sub->user_id === null) {
            return;
        }
        $user = (int) $sub->user_id;
        $policy = $sub->points_policy === null ? config('kala') : json_decode($sub->points_policy, true, flags: JSON_THROW_ON_ERROR);
        if ($event->to === 'COMPLETED') {
            $points = intdiv(Money::cents((string) $sub->total_amount), (int) $policy['earn_vnd_per_point'] * 100);
            $this->record($user, $points, 'ORDER_REWARD', $sub->id, 'Hoàn tất đơn '.$sub->id);
        }
        if (in_array($event->to, ['CANCELLED', 'RETURNED'], true)) {
            $this->reverse($user, 'REDEEM', $sub->id);
            $this->reverse($user, 'ORDER_REWARD', $sub->id);
            foreach (DB::table('productreviews')->where('suborder_id', $sub->id)->pluck('id') as $review) {
                $this->reverse($user, 'REVIEW_REWARD', $review);
            }
        }
    }

    public function review(CustomerReviewModerated $event): void
    {
        $review = DB::table('productreviews')->where('id', $event->reviewId)->first();
        if ($review === null || $review->user_id === null) {
            return;
        }
        if ($event->status === 'APPROVED' && DB::table('suborders')->where('id', $review->suborder_id)->where('status', 'DELIVERED')->exists()) {
            $this->record((int) $review->user_id, (int) config('kala.review_points'), 'REVIEW_REWARD', $review->id, 'Đánh giá đã duyệt '.$review->id);
        } elseif ($event->status === 'REJECTED') {
            $this->reverse((int) $review->user_id, 'REVIEW_REWARD', $review->id);
        }
    }
}
