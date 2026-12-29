<?php

namespace App\Services\Orders;

use App\Models\User;
use DateTimeInterface;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use stdClass;

/**
 * Ghi hồ sơ kiểm toán mỗi lần khách tự hủy đơn con (ordercancellationaudits), theo cách chấm điểm của bản Spring.
 *
 * Điểm rủi ro dựa trên tốc độ hủy và số đơn bị hủy trong 7/30 ngày (đếm theo đơn tổng, một đơn nhiều shop chỉ tính một).
 * Phần "giảm giá giữ lại" chỉ phát sinh với voucher toàn sàn (SCRUM-146), hiện luôn 0 vì voucher shop được hoàn lượt.
 * Chỉ ghi nhận; việc hạn chế dùng voucher thuộc phần quản trị.
 */
class CancellationAudit
{
    public function record(User $user, stdClass $suborder, ?string $couponId, string $reason): void
    {
        $eventKey = str_replace('-', '', $suborder->order_id).':'.str_replace('-', '', $suborder->id);
        if (DB::table('ordercancellationaudits')->where('event_key', $eventKey)->exists()) {
            return;
        }

        $now = now();
        $orders = fn (DateTimeInterface $since) => DB::table('ordercancellationaudits')->where('user_id', $user->id)
            ->where('created_at', '>=', $since)->distinct()->pluck('order_id')->push($suborder->order_id)->unique()->count();
        $weekly = $orders($now->copy()->subDays(7));
        $monthly = $orders($now->copy()->subDays(30));
        $minutes = max(0, (int) Carbon::parse((string) $suborder->ordered_at)->diffInMinutes($now));
        $score = self::score($minutes, $weekly, $monthly);

        DB::table('ordercancellationaudits')->insert([
            'id' => (string) Str::uuid(), 'user_id' => $user->id, 'order_id' => $suborder->order_id, 'suborder_id' => $suborder->id,
            'coupon_id' => $couponId, 'cancellation_reason' => Str::limit($reason, 500, ''), 'event_key' => $eventKey,
            'minutes_to_cancel' => $minutes, 'window_count' => $weekly, 'weekly_event_count' => $weekly, 'monthly_event_count' => $monthly,
            'coupon_discount_retained' => 0, 'retained_discount_7d' => 0, 'retained_discount_30d' => 0,
            'risk_score' => $score, 'risk_level' => self::level($score), 'created_at' => $now,
        ]);
    }

    /** Hủy nhanh chỉ là tín hiệu yếu; số lần hủy trong tuần/tháng mới quyết định mức rủi ro. */
    public static function score(int $minutes, int $weekly, int $monthly): int
    {
        $score = match (true) {
            $minutes < 2 => 5, $minutes < 10 => 3, $minutes < 30 => 2, $minutes < 120 => 1, default => 0,
        };
        $score += match (true) {
            $weekly >= 6 => 15, $weekly >= 4 => 10, $weekly >= 2 => 3, default => 0,
        };

        return $score + match (true) {
            $monthly >= 10 => 18, $monthly >= 7 => 12, $monthly >= 5 => 7, $monthly >= 3 => 3, default => 0,
        };
    }

    public static function level(int $score): string
    {
        return match (true) {
            $score >= 35 => 'BLACK', $score >= 20 => 'RED', $score >= 10 => 'YELLOW', default => 'LEVEL_1',
        };
    }
}
