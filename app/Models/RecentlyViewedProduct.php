<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * Một sản phẩm user đã xem (bảng recentlyviewedproduct, tên số ít theo "Danh sách bảng").
 * Mỗi user tối đa một dòng cho mỗi sản phẩm; xem lại chỉ cập nhật viewed_at và view_seq
 * (số thứ tự lượt xem tăng dần theo user, phân định các lượt xem trùng mili giây).
 *
 * @property string $id
 * @property int $user_id
 * @property string $product_id
 * @property Carbon|null $viewed_at
 * @property int $view_seq
 */
class RecentlyViewedProduct extends Model
{
    use HasUuids;

    protected $table = 'recentlyviewedproduct';

    public $timestamps = false;

    protected $fillable = ['user_id', 'product_id', 'viewed_at', 'view_seq'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['viewed_at' => 'datetime:Y-m-d H:i:s.v', 'view_seq' => 'integer'];
    }
}
