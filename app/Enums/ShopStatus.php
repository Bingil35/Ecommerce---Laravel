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

    /** Đã đóng hoặc bị khóa. */
    case Closed = 'CLOSED';
}
