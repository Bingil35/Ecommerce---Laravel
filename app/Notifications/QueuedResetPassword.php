<?php

namespace App\Notifications;

use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeEncrypted;
use Illuminate\Contracts\Queue\ShouldQueue;

/**
 * Mail đặt lại mật khẩu gửi qua hàng đợi: request POST /forgot-password chỉ ghi một job
 * (vài ms, nằm gọn trong Timebox 200 ms của PasswordBroker), nên email có hay không tồn
 * tại đều cho cùng thời gian phản hồi; lỗi SMTP xảy ra trong worker, không lộ ra ngoài.
 *
 * ShouldBeEncrypted: payload job (chứa token đặt lại mật khẩu) được mã hóa bằng APP_KEY
 * trước khi lưu vào bảng jobs.
 */
class QueuedResetPassword extends ResetPassword implements ShouldBeEncrypted, ShouldQueue
{
    use Queueable;

    /** Số lần thử khi SMTP lỗi tạm thời. */
    public int $tries = 3;

    public function __construct(#[\SensitiveParameter] $token)
    {
        parent::__construct($token);

        // Chỉ đẩy job sau khi transaction (nếu có) commit xong, để token đã nằm trong DB.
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
