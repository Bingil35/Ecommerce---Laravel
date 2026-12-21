<?php

namespace Tests\Feature\Reviews;

use App\Enums\ShopStatus;
use App\Models\Shop;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Feature\Reviews\Concerns\BuildsReviews;
use Tests\TestCase;

/**
 * Chủ shop xem đánh giá sản phẩm của shop mình và trả lời khách (SCRUM-98).
 */
class ShopReviewTest extends TestCase
{
    use BuildsReviews;
    use RefreshDatabase;

    private User $owner;

    private Shop $shop;

    private User $author;

    private string $low;

    private string $high;

    private string $foreign;

    protected function setUp(): void
    {
        parent::setUp();
        $this->owner = $this->seller();
        $this->shop = $this->shopOf($this->owner);
        $rival = $this->shopOf($this->seller(), 'Shop Khác');
        $this->author = $this->buyer();

        $cup = $this->productOf($this->sellable($this->shop, 'ly-gom', product: ['name' => 'Ly gốm']));
        $plate = $this->productOf($this->sellable($this->shop, 'dia-gom', product: ['name' => 'Đĩa gốm']));
        $this->low = $this->review($cup, $this->author, 1, 'Bị mẻ', now()->subHour()->toDateTimeString());
        $this->high = $this->review($plate, $this->buyer('Trần B'), 5, 'Rất đẹp');
        $this->foreign = $this->review($this->productOf($this->sellable($rival, 'ao', product: ['name' => 'Áo'])), $this->author, 3, 'Ổn');
    }

    private function reply(string $review, string $content = 'Shop xin lỗi, sẽ đổi hàng cho bạn.'): TestResponse
    {
        return $this->actingAs($this->owner)->postJson("/api/shop-owner/reviews/$review/reply", ['content' => $content]);
    }

    public function test_the_owner_sees_only_reviews_of_their_shop_with_filters(): void
    {
        $data = $this->actingAs($this->owner)->getJson('/api/shop-owner/reviews')->assertOk()->json('data');

        $this->assertSame(['average' => '3.00', 'count' => 2, 'unreplied' => 2], $data['summary']);
        $this->assertSame([['Rất đẹp', 'Đĩa gốm'], ['Bị mẻ', 'Ly gốm']],
            array_map(fn (array $item) => [$item['content'], $item['product']['name']], $data['items']));

        $this->reply($this->low)->assertOk();
        $ids = fn (string $query) => array_column($this->getJson("/api/shop-owner/reviews?$query")->json('data.items'), 'id');
        $this->assertSame([$this->high], $ids('filter=unreplied'));
        $this->assertSame([$this->low], $ids('filter=replied'));
        $this->assertSame([$this->low], $ids('rating=1'));
        $this->assertSame(1, $this->getJson('/api/shop-owner/reviews')->json('data.summary.unreplied'));
        $this->getJson('/api/shop-owner/reviews?filter=all')->assertUnprocessable()->assertJsonPath('errors.filter.0', 'Bộ lọc không hợp lệ.');

        $this->get('/shop-owner/reviews?filter=unreplied')->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('shop-owner/reviews')
            ->where('shopName', 'Shop Gốm')
            ->where('filters', ['filter' => 'unreplied', 'rating' => null])
            ->has('reviews.items', 1)
            ->where('reviews.items.0.id', $this->high));
    }

    public function test_the_owner_replies_once_and_the_reviewer_is_notified(): void
    {
        $this->reply($this->low, '  Shop xin lỗi, sẽ đổi hàng cho bạn.  ')->assertOk()
            ->assertJsonPath('message', 'Đã gửi trả lời đánh giá.')
            ->assertJsonPath('data.reply.content', 'Shop xin lỗi, sẽ đổi hàng cho bạn.')
            ->assertJsonPath('data.reply.shopName', 'Shop Gốm');

        $notice = DB::table('notifications')->where('user_id', $this->author->id)->sole();
        $this->assertSame(['REVIEW', $this->low, 'Shop Gốm đã trả lời đánh giá của bạn', 'Sản phẩm Ly gốm: Shop xin lỗi, sẽ đổi hàng cho bạn.'],
            [$notice->reference_type, $notice->reference_id, $notice->title, $notice->content]);

        $this->reply($this->low, 'Trả lời lần hai')->assertUnprocessable()->assertJsonPath('errors.content.0', 'Đánh giá này đã được trả lời.');
        $this->assertSame(1, DB::table('reviewreplies')->count());

        // Phản hồi hiện trên trang sản phẩm công khai.
        $this->getJson('/api/public/products/ly-gom/reviews')->assertJsonPath('data.items.0.reply.content', 'Shop xin lỗi, sẽ đổi hàng cho bạn.');
    }

    public function test_a_page_past_the_end_goes_back_to_the_last_page(): void
    {
        // Trả lời mục cuối của trang cuối ở bộ lọc "Chưa trả lời": tải lại trang đó thì về trang hợp lệ cuối cùng, giữ bộ lọc.
        $this->actingAs($this->owner)->get('/shop-owner/reviews?filter=unreplied&rating=5&page=2')
            ->assertRedirect('/shop-owner/reviews?filter=unreplied&rating=5');
        $this->reply($this->high)->assertOk();
        $this->get('/shop-owner/reviews?filter=unreplied&rating=5')->assertOk()
            ->assertInertia(fn (Assert $page) => $page->has('reviews.items', 0)->where('reviews.pagination.lastPage', 1));

        // API trả trang rỗng như cũ để ứng dụng khác tự xử lý.
        $this->getJson('/api/shop-owner/reviews?page=3')->assertOk()->assertJsonPath('data.items', [])->assertJsonPath('data.pagination.page', 3);
    }

    public function test_other_shops_reviews_invalid_replies_and_other_accounts_are_refused(): void
    {
        $this->reply($this->foreign)->assertNotFound()->assertJsonPath('message', 'Không tìm thấy đánh giá của shop.');
        $this->reply((string) Str::uuid())->assertNotFound();
        $this->reply($this->low, ' ')->assertUnprocessable()->assertJsonPath('errors.content.0', 'Vui lòng nhập nội dung trả lời.');
        $this->reply($this->low, str_repeat('a', 1001))->assertUnprocessable()->assertJsonPath('errors.content.0', 'Nội dung trả lời tối đa 1000 ký tự.');
        $this->assertSame(0, DB::table('reviewreplies')->count());

        $this->actingAs($this->author)->getJson('/api/shop-owner/reviews')->assertForbidden();
        $this->actingAs($this->author)->postJson("/api/shop-owner/reviews/$this->low/reply", ['content' => 'Giả làm shop'])->assertForbidden();

        $this->shop->forceFill(['status' => ShopStatus::Suspended])->save();
        $this->reply($this->low)->assertForbidden();

        $this->app['auth']->forgetGuards();
        $this->get('/shop-owner/reviews')->assertRedirect(route('login'));
    }
}
