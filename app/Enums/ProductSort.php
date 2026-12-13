<?php

namespace App\Enums;

/**
 * Cách sắp xếp danh sách sản phẩm công khai (sort của GET /api/public/products).
 */
enum ProductSort: string
{
    /** Liên quan nhất (mặc định): chưa chấm điểm khớp từ khóa, tạm xếp giá thấp nhất tăng dần. */
    case Relevance = 'relevance';
    case Newest = 'newest';
    case PriceAsc = 'price_asc';
    case PriceDesc = 'price_desc';
    case NameAsc = 'name_asc';
    case NameDesc = 'name_desc';
    case RatingDesc = 'rating_desc';
    case BestSelling = 'best_selling';
}
