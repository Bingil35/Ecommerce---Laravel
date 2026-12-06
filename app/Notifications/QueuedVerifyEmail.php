<?php

namespace App\Notifications;

use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;

/**
 * Mail xác minh email gửi qua hàng đợi: lỗi SMTP không làm hỏng request đăng ký
 * hoặc "Gửi lại email xác minh".
 */
class QueuedVerifyEmail extends VerifyEmail implements ShouldQueue
{
    use Queueable;

    /** Số lần thử khi SMTP lỗi tạm thời. */
    public int $tries = 3;

    public function __construct()
    {
        // CreateNewUser tạo user trong DB::transaction: chỉ đẩy job sau khi commit.
        $this->afterCommit();
    }

    /**
     * Thời gian chờ (giây) giữa các lần thử lại.
     *
     * @return array<int, int>
     */
    public function backoff(): array
    {
        return [10, 60];
    }
}
