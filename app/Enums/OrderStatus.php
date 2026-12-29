<?php

namespace App\Enums;

/**
 * Trạng thái đơn con (suborders.status), cùng bộ giá trị với bản Spring.
 *
 * Shop chuyển PENDING → CONFIRMED → SHIPPING; khách xác nhận đã nhận để chuyển sang DELIVERED.
 * Khách chỉ tự hủy được khi còn PENDING.
 */
enum OrderStatus: string
{
    case Pending = 'PENDING';
    case Confirmed = 'CONFIRMED';
    case Shipping = 'SHIPPING';
    case Delivered = 'DELIVERED';
    case Cancelled = 'CANCELLED';
    case Returned = 'RETURNED';

    public function nextForShop(): ?self
    {
        return match ($this) {
            self::Pending => self::Confirmed,
            self::Confirmed => self::Shipping,
            default => null,
        };
    }

    public function label(): string
    {
        return match ($this) {
            self::Pending => 'Chờ xác nhận',
            self::Confirmed => 'Đã xác nhận',
            self::Shipping => 'Đang giao',
            self::Delivered => 'Đã giao',
            self::Cancelled => 'Đã hủy',
            self::Returned => 'Đã hoàn trả',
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
