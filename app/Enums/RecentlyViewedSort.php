<?php

namespace App\Enums;

/**
 * Cách sắp xếp lịch sử sản phẩm đã xem (sort của GET /api/customer/recently-viewed, SCRUM-88).
 */
enum RecentlyViewedSort: string
{
    /** Xem gần đây (mặc định). */
    case ViewedDesc = 'viewed_desc';
    case ViewedAsc = 'viewed_asc';
    case PriceAsc = 'price_asc';
    case PriceDesc = 'price_desc';
}
