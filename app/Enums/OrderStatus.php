<?php

namespace App\Enums;

/**
 * Trạng thái đơn con (suborders.status), cùng bộ giá trị với bản Spring.
 *
 * Luồng: PENDING (chờ shop xác nhận) → SHIPPING (shop đã xác nhận, đang giao) → DELIVERED (khách xác nhận đã nhận).
 * Khách chỉ tự hủy được khi còn PENDING. CONFIRMED để dành cho luồng xử lý tại shop (SCRUM-126) nếu cần bước riêng.
 */
enum OrderStatus: string
{
    case Pending = 'PENDING';
    case Confirmed = 'CONFIRMED';
    case Shipping = 'SHIPPING';
    case Delivered = 'DELIVERED';
    case Cancelled = 'CANCELLED';

    public function label(): string
    {
        return match ($this) {
            self::Pending => 'Chờ xác nhận',
            self::Confirmed => 'Đã xác nhận',
            self::Shipping => 'Đang giao',
            self::Delivered => 'Đã giao',
            self::Cancelled => 'Đã hủy',
        };
    }

    /** Khách tự hủy: chỉ khi shop chưa xác nhận. */
    public function customerCanCancel(): bool
    {
        return $this === self::Pending;
    }

    /** Khách xác nhận đã nhận: chỉ khi hàng đang được giao. */
    public function customerCanConfirmReceived(): bool
    {
        return $this === self::Shipping;
    }
}
