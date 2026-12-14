<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property string $id
 * @property int|null $user_id
 * @property string|null $recipient_name
 * @property string|null $recipient_phone
 * @property string|null $province_city
 * @property string|null $province_code
 * @property string|null $ward
 * @property string|null $ward_code
 * @property string|null $address_detail
 * @property bool $is_default
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
class UserAddress extends Model
{
    use HasUuids;

    protected $table = 'useraddresses';

    protected $fillable = [
        'recipient_name',
        'recipient_phone',
        'province_city',
        'province_code',
        'ward',
        'ward_code',
        'address_detail',
    ];

    protected $attributes = ['is_default' => false];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['is_default' => 'boolean'];
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
