<?php

namespace Tests\Feature\Reviews;

use App\Models\Shop;
use App\Models\User;
use App\Services\Orders\CustomerReviews;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia as Assert;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Feature\Reviews\Concerns\BuildsReviews;
use Tests\TestCase;

/**
 * Khách đánh giá sản phẩm đã nhận và thích/bỏ thích đánh giá (SCRUM-98, SCRUM-99).
 */
class CustomerReviewApiTest extends TestCase
{
    use BuildsReviews;
    use RefreshDatabase;

    private User $owner;

    private Shop $shop;

    private User $buyer;

    private string $variant;

    private string $suborder;

    protected function setUp(): void
    {
        parent::setUp();
        $this->owner = $this->seller();
        $this->shop = $this->shopOf($this->owner);
        $this->buyer = $this->buyer();
        $this->variant = $this->sellable($this->shop, 'ly-gom', '120000', product: ['name' => 'Ly gốm']);
        $this->suborder = $this->deliveredPurchase($this->buyer, $this->variant);
    }

    /** @param array<string, mixed> $data */
    private function write(User $user, array $data = [], bool $approve = true): TestResponse
    {
        $response = $this->actingAs($user)->postJson('/api/customer/reviews', [
            'suborderId' => $this->suborder, 'variantId' => $this->variant, 'rating' => 5, ...$data,
        ]);
        if ($approve && $response->status() === 201) {
            $this->approve((string) $response->json('data.id'));
        }

        return $response;
    }

    private function approve(string $id): void
    {
        $admin = User::factory()->create();
        $admin->assignRole('ADMIN');
        app(CustomerReviews::class)->moderate($admin, $id, 'APPROVED', null);
    }

    /** @return array{0: string, 1: int} */
    private function rating(string $table, string $id): array
    {
        $row = DB::table($table)->where('id', $id)->first(['rating_average', 'rating_count']);

        return [number_format((float) $row?->rating_average, 2, '.', ''), (int) $row?->rating_count];
    }

    public function test_a_buyer_reviews_a_delivered_item_and_the_product_and_shop_ratings_follow(): void
    {
        $review = $this->write($this->buyer, ['rating' => 4, 'content' => '  Ly đẹp, giao nhanh.  '], approve: false)->assertCreated()
            ->assertJsonPath('message', 'Cảm ơn bạn đã đánh giá sản phẩm.')
            ->assertJsonPath('data.rating', 4)
            ->assertJsonPath('data.content', 'Ly đẹp, giao nhanh.')
            ->assertJsonPath('data.author', 'N***n')
            ->assertJsonPath('data.likes', 0)
            ->assertJsonPath('data.reply', null)
            ->json('data.id');

        $this->assertSame(['0.00', 0], $this->rating('products', $this->productOf($this->variant)));
        $this->getJson('/api/public/products/ly-gom/reviews')->assertJsonCount(0, 'data.items');
        $this->approve($review);
        $this->assertSame(['4.00', 1], $this->rating('products', $this->productOf($this->variant)));
        $this->assertSame(['4.00', 1], $this->rating('shops', $this->shop->id));

        // Khách thứ hai chấm 5 sao: trung bình (4 + 5) / 2.
        $second = $this->buyer('Trần Thị Bình');
        $this->suborder = $this->deliveredPurchase($second, $this->variant);
        $this->write($second)->assertCreated();
        $this->assertSame(['4.50', 2], $this->rating('products', $this->productOf($this->variant)));
        $this->assertSame(['4.50', 2], $this->rating('shops', $this->shop->id));

        // Chủ shop được báo khi có đánh giá mới.
        $notice = DB::table('notifications')->where('user_id', $this->owner->id)->where('reference_id', $review)->sole();
        $this->assertSame(['REVIEW', 'Đánh giá mới 4 sao cho Ly gốm', 'Ly đẹp, giao nhanh.'], [$notice->reference_type, $notice->title, $notice->content]);
        $this->assertSame(2, DB::table('notifications')->where('user_id', $this->owner->id)->where('reference_type', 'REVIEW')->count());
    }

    public function test_the_owner_sees_new_reviews_and_the_buyer_sees_the_reply(): void
    {
        $this->withoutVite();
        $review = $this->write($this->buyer, ['rating' => 4, 'content' => 'Ly đẹp.'])->assertCreated()->json('data.id');

        // Chủ shop: hộp "Đánh giá mới" ở trang đánh giá của shop.
        $this->actingAs($this->owner)->get('/shop-owner/reviews')->assertOk()->assertInertia(fn (Assert $page) => $page
            ->has('updates', 1)
            ->where('updates.0.title', 'Đánh giá mới 4 sao cho Ly gốm')
            ->where('updates.0.content', 'Ly đẹp.')
            ->where('updates.0.product', ['name' => 'Ly gốm', 'slug' => 'ly-gom']));

        // Khách: hộp "Phản hồi đánh giá" ở trang Đơn hàng của tôi, dẫn tới sản phẩm.
        $this->postJson("/api/shop-owner/reviews/$review/reply", ['content' => 'Cảm ơn bạn!'])->assertOk();
        $this->actingAs($this->buyer)->get('/account/orders')->assertOk()->assertInertia(fn (Assert $page) => $page
            ->has('reviewUpdates', 1)
            ->where('reviewUpdates.0.title', 'Shop Gốm đã trả lời đánh giá của bạn')
            ->where('reviewUpdates.0.content', 'Sản phẩm Ly gốm: Cảm ơn bạn!')
            ->where('reviewUpdates.0.product.slug', 'ly-gom'));

        // Người khác không thấy; sản phẩm ngừng bán thì vẫn báo nhưng không dẫn link.
        $this->actingAs($this->buyer('Lê C'))->get('/account/orders')->assertInertia(fn (Assert $page) => $page->has('reviewUpdates', 0));
        DB::table('products')->where('id', $this->productOf($this->variant))->update(['status' => 'INACTIVE']);
        $this->actingAs($this->buyer)->get('/account/orders')->assertInertia(fn (Assert $page) => $page
            ->where('reviewUpdates.0.product', ['name' => 'Ly gốm', 'slug' => null]));
    }

    /**
     * Câu lệnh chạy trong giao dịch, theo thứ tự.
     *
     * @return list<string>
     */
    private function transactionQueries(callable $action): array
    {
        $outer = DB::transactionLevel();
        $queries = [];
        DB::listen(function ($query) use (&$queries, $outer): void {
            if (DB::transactionLevel() > $outer) {
                $queries[] = $query->sql;
            }
        });
        $action();

        return $queries;
    }

    public function test_a_review_locks_shop_product_and_variant_in_order_before_reading_anything(): void
    {
        $queries = $this->transactionQueries(fn () => $this->write($this->buyer)->assertCreated());

        // Chủ shop trước shop khi quản trị; shop trước sản phẩm và biến thể khi lưu sản phẩm.
        // Chưa có câu đọc nào trước các khóa: MySQL chụp dữ liệu từ câu đọc đầu tiên, đọc sớm thì tính thiếu đánh giá.
        $this->assertSame('update "users" set "updated_at" = updated_at where "id" = ?', $queries[0]);
        $locks = array_slice($queries, 1, 4);
        $this->assertSame([
            'select "id" from "users" where "id" in (?, ?) order by "id" asc',
            'select "owner_user_id" from "shops" where "id" = ? limit 1',
            'select "id" from "products" where "id" = ? limit 1',
            'select "id" from "product_variants" where "id" = ? limit 1',
        ], $locks);
        $this->assertStringContainsString('from "orderdetails" as "d"', $queries[5]);
    }

    public function test_a_reply_locks_the_shop_before_the_review_and_product(): void
    {
        $review = $this->write($this->buyer)->assertCreated()->json('data.id');

        $queries = $this->transactionQueries(fn () => $this->actingAs($this->owner)
            ->postJson("/api/shop-owner/reviews/$review/reply", ['content' => 'Cảm ơn bạn!'])->assertOk());

        $this->assertSame('select "id" from "users" where "id" in (?) order by "id" asc', $queries[0]);
        $this->assertSame('select "id" from "shops" where "id" = ? limit 1', $queries[1]);
        $this->assertStringContainsString('from "productreviews" as "r" inner join "products" as "p"', $queries[2]);
    }

    public function test_a_star_only_review_is_allowed(): void
    {
        $id = $this->write($this->buyer, ['rating' => 3, 'content' => '   '])->assertCreated()->assertJsonPath('data.content', null)->json('data.id');

        $this->assertNull(DB::table('productreviews')->where('id', $id)->value('content'));
        $this->assertSame('Khách chỉ chấm điểm, không viết nhận xét.', DB::table('notifications')->where('reference_id', $id)->value('content'));
    }

    public function test_only_delivered_items_from_the_buyers_own_orders_can_be_reviewed(): void
    {
        $stranger = $this->buyer('Lê Văn C');
        $this->write($stranger)->assertNotFound()->assertJsonPath('message', 'Không tìm thấy sản phẩm này trong đơn hàng của bạn.');

        $other = $this->sellable($this->shop, 'dia-gom', '50000');
        $this->write($this->buyer, ['variantId' => $other])->assertNotFound();

        foreach (['PENDING', 'CONFIRMED', 'SHIPPING', 'CANCELLED'] as $status) {
            DB::table('suborders')->where('id', $this->suborder)->update(['status' => $status]);
            $this->write($this->buyer)->assertUnprocessable()
                ->assertJsonPath('errors.suborderId.0', 'Bạn chỉ có thể đánh giá sau khi đã nhận hàng.');
        }

        $this->assertSame(0, DB::table('productreviews')->count());
        $this->assertSame(0, DB::table('notifications')->where('reference_type', 'REVIEW')->count());
    }

    public function test_each_item_is_reviewed_once_per_order_but_a_new_order_can_be_reviewed_again(): void
    {
        $this->write($this->buyer)->assertCreated();
        $this->write($this->buyer, ['rating' => 1])->assertUnprocessable()
            ->assertJsonPath('errors.variantId.0', 'Bạn đã đánh giá sản phẩm này trong đơn hàng này.');

        $this->suborder = $this->deliveredPurchase($this->buyer, $this->variant);
        $this->write($this->buyer, ['rating' => 3])->assertCreated();

        $this->assertSame(2, DB::table('productreviews')->where('user_id', $this->buyer->id)->count());
        $this->assertSame(['4.00', 2], $this->rating('products', $this->productOf($this->variant)));
    }

    /** @return array<string, array{0: array<string, mixed>, 1: string, 2: string}> */
    public static function invalid(): array
    {
        return [
            'thiếu số sao' => [['rating' => null], 'rating', 'Vui lòng chọn số sao.'],
            '0 sao' => [['rating' => 0], 'rating', 'Số sao phải từ 1 đến 5.'],
            '6 sao' => [['rating' => 6], 'rating', 'Số sao phải từ 1 đến 5.'],
            'nhận xét quá dài' => [['content' => str_repeat('a', 1001)], 'content', 'Nhận xét tối đa 1000 ký tự.'],
            'đơn sai định dạng' => [['suborderId' => 'abc'], 'suborderId', 'Đơn hàng không hợp lệ.'],
            'thiếu sản phẩm' => [['variantId' => null], 'variantId', 'Thiếu sản phẩm cần đánh giá.'],
        ];
    }

    /** @param array<string, mixed> $data */
    #[DataProvider('invalid')]
    public function test_invalid_reviews_get_vietnamese_messages(array $data, string $field, string $message): void
    {
        $this->write($this->buyer, $data)->assertUnprocessable()->assertJsonPath("errors.$field.0", $message);
        $this->assertSame(0, DB::table('productreviews')->count());
    }

    public function test_likes_are_idempotent_and_authors_cannot_like_their_own_review(): void
    {
        $review = (string) $this->write($this->buyer)->assertCreated()->json('data.id');
        $fan = $this->buyer('Phạm D');

        foreach ([1, 2] as $attempt) {
            $this->actingAs($fan)->putJson("/api/customer/reviews/$review/like")->assertOk()
                ->assertJsonPath('data', ['liked' => true, 'likes' => 1]);
        }
        $this->getJson("/api/customer/reviews/likes?ids[]=$review&ids[]=".Str::uuid())->assertOk()->assertJsonPath('data.liked', [$review]);

        foreach ([1, 2] as $attempt) {
            $this->deleteJson("/api/customer/reviews/$review/like")->assertOk()->assertJsonPath('data', ['liked' => false, 'likes' => 0]);
        }
        $this->getJson("/api/customer/reviews/likes?ids[]=$review")->assertOk()->assertJsonPath('data.liked', []);

        $this->actingAs($this->buyer)->putJson("/api/customer/reviews/$review/like")->assertUnprocessable()
            ->assertJsonPath('errors.review.0', 'Bạn không thể thích đánh giá của chính mình.');
        $this->actingAs($fan)->putJson('/api/customer/reviews/'.Str::uuid().'/like')->assertNotFound()->assertJsonPath('message', 'Không tìm thấy đánh giá.');
        $this->putJson('/api/customer/reviews/khong-phai-uuid/like')->assertNotFound();

        // Sản phẩm ngừng bán thì đánh giá của nó không còn công khai, không thích được.
        DB::table('products')->where('id', $this->productOf($this->variant))->update(['status' => 'INACTIVE']);
        $this->putJson("/api/customer/reviews/$review/like")->assertNotFound();
        $this->assertSame(0, DB::table('productreviewlikes')->count());
    }

    public function test_guests_and_accounts_without_the_customer_role_cannot_write_or_like(): void
    {
        $review = (string) $this->write($this->buyer)->assertCreated()->json('data.id');
        $this->app['auth']->forgetGuards();

        $this->postJson('/api/customer/reviews', [])->assertUnauthorized();
        $this->putJson("/api/customer/reviews/$review/like")->assertUnauthorized();

        $this->actingAs($this->owner)->putJson("/api/customer/reviews/$review/like")->assertForbidden();
        $this->actingAs($this->owner)->postJson('/api/customer/reviews', [])->assertForbidden();
    }

    public function test_the_order_detail_tells_which_items_can_be_reviewed(): void
    {
        $order = (string) DB::table('suborders')->where('id', $this->suborder)->value('order_id');
        $item = fn () => $this->actingAs($this->buyer)->getJson("/api/customer/orders/$order")->assertOk()->json('data.suborders.0.items.0');

        $this->assertSame([$this->variant, true, null], array_values(array_intersect_key($item(), array_flip(['variantId', 'canReview', 'review']))));

        $review = (string) $this->write($this->buyer, ['rating' => 2])->json('data.id');
        $this->assertSame([false, ['id' => $review, 'rating' => 2]], [$item()['canReview'], $item()['review']]);

        // Đơn đang giao chưa đánh giá được.
        $shipping = $this->deliveredPurchase($this->buyer, $this->variant, status: 'SHIPPING');
        $order = (string) DB::table('suborders')->where('id', $shipping)->value('order_id');
        $this->assertFalse($this->getJson("/api/customer/orders/$order")->json('data.suborders.0.items.0.canReview'));
    }
}
