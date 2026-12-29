<?php

namespace App\Services\Orders;

use App\Events\CustomerReviewModerated;
use App\Models\User;
use App\Services\Reviews\ProductReviews;
use Illuminate\Support\Facades\DB;

class CustomerReviews
{
    public function submit(User $buyer, string $suborder, string $product, int $rating, string $body): string
    {
        $eligible = DB::table('suborders as s')->join('orders as o', 'o.id', '=', 's.order_id')
            ->where('s.id', $suborder)->where('o.user_id', $buyer->id)->where('s.status', 'DELIVERED')->exists();
        $variant = DB::table('orderdetails')->where('suborder_id', $suborder)->where('product_id', $product)->value('variant_id');
        abort_unless($eligible && $variant !== null, 403);
        abort_if(DB::table('productreviews')->where('suborder_id', $suborder)->where('product_id', $product)->exists(), 409, 'Bạn đã đánh giá sản phẩm trong đơn này.');
        $result = app(ProductReviews::class)->create($buyer, $suborder, $variant, $rating, $body);

        return $result['id'];
    }

    public function moderate(User $admin, string $id, string $status, ?string $note): void
    {
        abort_unless($admin->hasRole('ADMIN'), 403);
        $target = DB::table('productreviews as r')->leftJoin('products as p', 'p.id', '=', 'r.product_id')
            ->leftJoin('shops as s', 's.id', '=', 'p.shop_id')->where('r.id', $id)
            ->first(['r.user_id', 'r.product_id', 'p.shop_id', 's.owner_user_id']);
        abort_if($target === null, 404);
        DB::transaction(function () use ($id, $status, $note, $target): void {
            if (DB::getDriverName() === 'sqlite') {
                Checkout::lockBuyer((int) ($target->user_id ?? $target->owner_user_id));
            }
            $users = array_filter([$target->user_id, $target->owner_user_id], fn ($value) => $value !== null);
            User::query()->whereIn('id', $users)->orderBy('id')->lockForUpdate()->get();
            DB::table('shops')->where('id', $target->shop_id)->lockForUpdate()->first();
            DB::table('products')->where('id', $target->product_id)->lockForUpdate()->first();
            $review = DB::table('productreviews')->where('id', $id)->lockForUpdate()->first();
            abort_if($review === null, 404);
            if ($status === 'APPROVED') {
                abort_unless(DB::table('suborders')->where('id', $review->suborder_id)->where('status', 'DELIVERED')->exists(), 409, 'Đơn đã hoàn, không thể duyệt đánh giá.');
            }
            DB::table('products')->where('id', $review->product_id)->lockForUpdate()->first();
            DB::table('productreviews')->where('id', $id)->update(['status' => $status, 'moderation_note' => $note, 'updated_at' => now()]);
            app(ProductReviews::class)->refreshRatings($review->product_id, $target->shop_id);
            event(new CustomerReviewModerated($id, $status));
        }, 5);
    }
}
