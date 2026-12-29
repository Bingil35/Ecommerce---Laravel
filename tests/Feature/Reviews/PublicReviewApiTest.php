<?php

namespace Tests\Feature\Reviews;

use App\Models\Shop;
use App\Models\User;
use App\Services\Orders\CustomerReviews;
use App\Services\Reviews\ProductReviews;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Feature\Reviews\Concerns\BuildsReviews;
use Tests\TestCase;

/**
 * Đánh giá công khai trên trang sản phẩm (SCRUM-98): tổng quan theo số sao, lọc, sắp xếp, phân trang.
 */
class PublicReviewApiTest extends TestCase
{
    use BuildsReviews;
    use RefreshDatabase;

    private Shop $shop;

    private string $variant;

    private string $product;

    protected function setUp(): void
    {
        parent::setUp();
        $this->shop = $this->shopOf($this->seller());
        $this->variant = $this->sellable($this->shop, 'ly-gom', '120000', product: ['name' => 'Ly gốm']);
        $this->product = $this->productOf($this->variant);
    }

    public function test_guests_see_a_summary_and_the_newest_reviews_with_the_shop_reply(): void
    {
        // Đánh giá đi qua đơn hàng thật: phân loại hiện đúng như lúc đặt.
        $this->withOptions($this->variant, 'Kem', 'M');
        $buyer = $this->buyer();
        $suborder = $this->deliveredPurchase($buyer, $this->variant);
        $newest = (string) $this->actingAs($buyer)->postJson('/api/customer/reviews', [
            'suborderId' => $suborder, 'variantId' => $this->variant, 'rating' => 4, 'content' => 'Men đẹp',
        ])->assertCreated()->json('data.id');
        $admin = User::factory()->create();
        $admin->assignRole('ADMIN');
        app(CustomerReviews::class)->moderate($admin, $newest, 'APPROVED', null);
        DB::table('reviewreplies')->insert([
            'id' => (string) Str::uuid(), 'review_id' => $newest, 'shop_id' => $this->shop->id, 'content' => 'Cảm ơn bạn!', 'created_at' => now(),
        ]);
        $this->review($this->product, $this->buyer('Trần Thị Bình'), 5, 'Rất thích', now()->subDay()->toDateTimeString());
        $this->review($this->product, $this->buyer('Hà'), 2, null, now()->subDays(2)->toDateTimeString());
        $this->app['auth']->forgetGuards();

        $data = $this->getJson('/api/public/products/ly-gom/reviews')->assertOk()
            ->assertJsonPath('message', 'Lấy đánh giá sản phẩm thành công.')->json('data');

        $this->assertSame(['average' => '3.67', 'count' => 3], array_intersect_key($data['summary'], ['average' => 1, 'count' => 1]));
        $this->assertSame([5 => 1, 4 => 1, 3 => 0, 2 => 1, 1 => 0], array_column($data['summary']['distribution'], 'count', 'rating'));
        $this->assertSame(['N***n', 'T***h', 'H***'], array_column($data['items'], 'author'));
        $this->assertSame(['Màu: Kem, Size: M', 'Cảm ơn bạn!', 'Shop Gốm'],
            [$data['items'][0]['variant'], $data['items'][0]['reply']['content'], $data['items'][0]['reply']['shopName']]);
        $this->assertNull($data['items'][1]['variant']);
        $this->assertSame(['page' => 1, 'perPage' => 10, 'total' => 3, 'lastPage' => 1], $data['pagination']);

        // Không lộ thông tin cá nhân của người đánh giá.
        $json = json_encode($data, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
        $this->assertStringNotContainsString($buyer->email, $json);
        $this->assertStringNotContainsString('Nguyễn Văn An', $json);
        $this->assertArrayNotHasKey('userId', $data['items'][0]);
    }

    public function test_reviews_can_be_filtered_by_stars_sorted_by_helpfulness_and_paged(): void
    {
        $fans = [$this->buyer('Fan 1'), $this->buyer('Fan 2')];
        $ids = [];
        foreach (range(1, 12) as $i) {
            $ids[$i] = $this->review($this->product, $this->buyer("Khách $i"), $i % 5 + 1, "Đánh giá $i", now()->subMinutes(100 - $i)->toDateTimeString());
        }
        foreach ($fans as $fan) {
            DB::table('productreviewlikes')->insert(['id' => (string) Str::uuid(), 'review_id' => $ids[3], 'user_id' => $fan->id, 'created_at' => now()]);
        }
        DB::table('productreviewlikes')->insert(['id' => (string) Str::uuid(), 'review_id' => $ids[7], 'user_id' => $fans[0]->id, 'created_at' => now()]);

        $page = $this->getJson('/api/public/products/ly-gom/reviews')->json('data');
        $this->assertSame(['Đánh giá 12', 10, 12, 2], [$page['items'][0]['content'], count($page['items']), $page['pagination']['total'], $page['pagination']['lastPage']]);
        $this->assertSame(['Đánh giá 2', 'Đánh giá 1'], array_column($this->getJson('/api/public/products/ly-gom/reviews?page=2')->json('data.items'), 'content'));

        $helpful = $this->getJson('/api/public/products/ly-gom/reviews?sort=helpful')->json('data.items');
        $this->assertSame([['Đánh giá 3', 2], ['Đánh giá 7', 1], ['Đánh giá 12', 0]],
            array_map(fn (array $item) => [$item['content'], $item['likes']], array_slice($helpful, 0, 3)));

        // 4 sao: các đánh giá có i % 5 = 3, tức 3 và 8; tổng quan vẫn tính trên mọi đánh giá.
        $four = $this->getJson('/api/public/products/ly-gom/reviews?rating=4')->json('data');
        $this->assertSame(['Đánh giá 8', 'Đánh giá 3'], array_column($four['items'], 'content'));
        $this->assertSame(12, $four['summary']['count']);
    }

    public function test_unlisted_products_and_bad_parameters(): void
    {
        $this->getJson('/api/public/products/khong-co/reviews')->assertNotFound()->assertJsonPath('message', 'Không tìm thấy sản phẩm.');
        DB::table('products')->where('id', $this->product)->update(['status' => 'INACTIVE']);
        $this->getJson('/api/public/products/ly-gom/reviews')->assertNotFound();
        DB::table('products')->where('id', $this->product)->update(['status' => 'ACTIVE']);

        $this->getJson('/api/public/products/ly-gom/reviews?rating=6')->assertUnprocessable()->assertJsonPath('errors.rating.0', 'Số sao phải từ 1 đến 5.');
        $this->getJson('/api/public/products/ly-gom/reviews?sort=cheap')->assertUnprocessable()->assertJsonPath('errors.sort.0', 'Cách sắp xếp không hợp lệ.');
        $this->getJson('/api/public/products/ly-gom/reviews?page=0')->assertUnprocessable()->assertJsonPath('errors.page.0', 'Số trang không hợp lệ.');
        $this->getJson('/api/public/products/ly-gom/reviews')->assertOk()
            ->assertJsonPath('data.summary', ['average' => '0.00', 'count' => 0, 'distribution' => [
                ['rating' => 5, 'count' => 0], ['rating' => 4, 'count' => 0], ['rating' => 3, 'count' => 0], ['rating' => 2, 'count' => 0], ['rating' => 1, 'count' => 0],
            ]])->assertJsonPath('data.items', []);
    }

    public function test_reviews_stay_when_the_reviewer_account_is_deleted(): void
    {
        $author = $this->buyer();
        $this->review($this->product, $author, 5, 'Vẫn còn');
        $author->delete();

        $this->getJson('/api/public/products/ly-gom/reviews')->assertOk()
            ->assertJsonPath('data.items.0.author', 'Người dùng đã xóa')->assertJsonPath('data.items.0.content', 'Vẫn còn');
    }

    public function test_names_are_masked(): void
    {
        $this->assertSame(['N***n', 'A***', 'B***', 'Khách hàng', 'Đ***ạ'],
            array_map(ProductReviews::maskName(...), ['Nguyễn Văn An', 'An', 'B', '  ', 'Đặng Thị Hạ']));
    }
}
