<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * @property string $id
 * @property string|null $shop_id
 * @property string $code
 * @property string $scope
 * @property string $discount_type
 * @property int $discount_value
 * @property string|null $minimum_order
 * @property string|null $maximum_discount
 * @property int|null $usage_limit
 * @property int $used_count
 * @property Carbon|null $start_at
 * @property Carbon|null $end_at
 * @property string $status
 * @property int $revision
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
class Coupon extends Model
{
    use HasUuids;

    public const MAX_COUNT = 2147483647;

    protected $guarded = ['id', 'used_count', 'revision'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'discount_value' => 'integer', 'usage_limit' => 'integer', 'used_count' => 'integer',
            'revision' => 'integer', 'minimum_order' => 'decimal:2', 'maximum_discount' => 'decimal:2',
            'start_at' => 'datetime', 'end_at' => 'datetime',
        ];
    }
}
