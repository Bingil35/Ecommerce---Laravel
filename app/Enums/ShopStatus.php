<?php

namespace App\Enums;

/**
 * Trạng thái cửa hàng. Giá trị viết hoa để khớp với chuỗi frontend React đang dùng.
 */
enum ShopStatus: string
{
    /** Vừa đăng ký, chờ admin duyệt. */
    case Pending = 'PENDING';

    /** Đã được duyệt, đang hoạt động. */
    case Active = 'ACTIVE';

    /** Admin từ chối hồ sơ đăng ký. */
    case Rejected = 'REJECTED';

    case Paused = 'PAUSED';

    case Suspended = 'SUSPENDED';

    /** Ngừng hoạt động vĩnh viễn. */
    case Closed = 'CLOSED';

    public function canToggleSellingPause(): bool
    {
        return $this === self::Active || $this === self::Paused;
    }

    public function isRestricted(): bool
    {
        return $this === self::Suspended || $this === self::Closed;
    }
}
