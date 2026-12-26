<?php

namespace App\Enums;

/**
 * Cách sắp xếp danh sách yêu thích (sort của GET /api/customer/wishlist, SCRUM-88).
 */
enum WishlistSort: string
{
    /** Mới thêm gần đây (mặc định). */
    case Newest = 'newest';
    case Oldest = 'oldest';
    case PriceAsc = 'price_asc';
    case PriceDesc = 'price_desc';
    case RatingDesc = 'rating_desc';
}
