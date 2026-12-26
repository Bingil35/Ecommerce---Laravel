<?php

namespace App\Services\Orders;

use App\Enums\OrderStatus;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use stdClass;

class OrderHistory
{
    public static function record(string $suborder, OrderStatus $from, OrderStatus $to, User $actor, string $note): void
    {
        DB::table('orderstatushistories')->insert([
            'id' => (string) Str::uuid(), 'suborder_id' => $suborder, 'old_status' => $from->value, 'new_status' => $to->value,
            'changed_by' => $actor->id, 'note' => Str::limit($note, 255, ''), 'created_at' => now(),
        ]);
    }

    /**
     * @template TKey of array-key
     *
     * @param  Collection<TKey, stdClass>  $rows
     * @return Collection<TKey, stdClass>
     */
    public static function sort(Collection $rows): Collection
    {
        // Multiple steps can occur within the same database timestamp.
        $rank = array_flip(array_column(OrderStatus::cases(), 'value'));

        return $rows->sortBy([
            ['created_at', 'asc'],
            fn (stdClass $a, stdClass $b) => ($rank[$a->new_status] ?? 99) <=> ($rank[$b->new_status] ?? 99),
        ]);
    }
}
