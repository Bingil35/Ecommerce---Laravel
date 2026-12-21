<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * Danh sách yêu thích của một tài khoản (bảng wishlists, mỗi user tối đa một dòng).
 * Các dòng sản phẩm (wishlistitems) đọc/ghi bằng query builder trong CustomerWishlist.
 *
 * @property string $id
 * @property int $user_id
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
class Wishlist extends Model
{
    use HasUuids;

    protected $fillable = ['user_id'];
}
