<?php

namespace App\Services\Orders;

use App\Events\CustomerReviewModerated;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class CustomerReviews
{
    public function submit(User $buyer, string $suborder, string $product, int $rating, string $body): string
    {
        return DB::transaction(function () use ($buyer, $suborder, $product, $rating, $body): string {
            Checkout::lockBuyer($buyer->id);
            $eligible = DB::table('suborders as s')->join('orders as o', 'o.id', '=', 's.order_id')
                ->where('s.id', $suborder)->where('o.user_id', $buyer->id)->where('s.status', 'COMPLETED')->exists();
            abort_unless($eligible && DB::table('order_lines')->where('suborder_id', $suborder)->where('product_id', $product)->exists(), 403);
            abort_if(DB::table('customer_reviews')->where('suborder_id', $suborder)->where('product_id', $product)->exists(), 409, 'Bạn đã đánh giá sản phẩm trong đơn này.');
            $id = (string) Str::uuid();
            DB::table('customer_reviews')->insert(['id' => $id, 'suborder_id' => $suborder, 'product_id' => $product, 'user_id' => $buyer->id,
                'rating' => $rating, 'body' => $body, 'status' => 'PENDING', 'created_at' => now(), 'updated_at' => now()]);

            return $id;
        }, 5);
    }

    public function moderate(User $admin, string $id, string $status, ?string $note): void
    {
        abort_unless($admin->hasRole('ADMIN'), 403);
        DB::transaction(function () use ($id, $status, $note): void {
            if (DB::getDriverName() === 'sqlite') {
                DB::table('customer_reviews')->where('id', $id)->update(['updated_at' => DB::raw('updated_at')]);
            }
            $found = DB::table('customer_reviews')->where('id', $id)->first();
            abort_if($found === null, 404);
            if ($found->user_id !== null) {
                Checkout::lockBuyer((int) $found->user_id);
            }
            $review = DB::table('customer_reviews')->where('id', $id)->lockForUpdate()->first();
            abort_if($review === null, 404);
            if ($status === 'APPROVED') {
                abort_unless(DB::table('suborders')->where('id', $review->suborder_id)->where('status', 'COMPLETED')->exists(), 409, 'Đơn đã hoàn, không thể duyệt đánh giá.');
            }
            DB::table('products')->where('id', $review->product_id)->lockForUpdate()->first();
            DB::table('customer_reviews')->where('id', $id)->update(['status' => $status, 'moderation_note' => $note, 'updated_at' => now()]);
            // Current reads include another moderator's committed reviews even
            // when this transaction opened an earlier InnoDB snapshot.
            $ratings = DB::table('customer_reviews')->where('product_id', $review->product_id)->where('status', 'APPROVED')->lockForUpdate()->get(['rating']);
            $sum = 0;
            foreach ($ratings as $rating) {
                $sum += (int) $rating->rating;
            }
            DB::table('products')->where('id', $review->product_id)->update(['rating_average' => $ratings->isEmpty() ? 0 : $sum / $ratings->count(), 'rating_count' => $ratings->count()]);
            event(new CustomerReviewModerated($id, $status));
        }, 5);
    }
}
