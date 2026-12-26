<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\Feature\Cart\Concerns\BuildsCart;
use Tests\TestCase;

class ChatTest extends TestCase
{
    use BuildsCart, RefreshDatabase;

    private const START = '/api/chat/customer/conversations';

    private const OWNER = '/api/chat/shop-owner/conversations';

    private User $buyer;

    private User $owner;

    private string $shop;

    private string $url;

    private string $productId;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        $this->buyer = $this->customer();
        $this->owner = User::factory()->create();
        $this->owner->assignRole('SHOP_OWNER');
        $shop = $this->openShop(['owner_user_id' => $this->owner->id]);
        $this->shop = $shop->id;
        $this->productId = $this->product($shop, 'ao-xanh');
        $id = $this->actingAs($this->buyer)->postJson(self::START, ['shopId' => $this->shop])->assertOk()->json('data.id');
        $this->url = '/api/chat/conversations/'.$id;
    }

    public function test_retries_unread_boundary_and_reply(): void
    {
        $this->postJson(self::START, ['shopId' => $this->shop])->assertOk();
        $this->assertDatabaseCount('conversations', 1);
        $payload = ['type' => 'TEXT', 'content' => 'Còn hàng không?', 'clientId' => (string) Str::uuid()];
        $id = $this->postJson($this->url.'/messages', $payload)->assertCreated()->json('data.id');
        $this->postJson($this->url.'/messages', $payload)->assertOk()->assertJsonPath('data.id', $id);
        $this->postJson($this->url.'/messages', ['type' => 'TEXT', 'content' => 'Size M'])->assertCreated();
        $this->getJson(self::START)->assertJsonPath('data.data.0.unread', 0);
        $this->actingAs($this->owner)->getJson(self::OWNER)->assertJsonPath('data.data.0.unread', 2);
        $this->getJson($this->url.'/messages')->assertJsonPath('data.items.0.text', 'Còn hàng không?');
        $this->putJson($this->url.'/read', ['through' => $id])->assertOk();
        $this->putJson($this->url.'/read', ['through' => $id])->assertOk();
        $this->getJson(self::OWNER)->assertJsonPath('data.data.0.unread', 1);
        $this->postJson($this->url.'/messages', ['type' => 'TEXT', 'content' => 'Còn'])->assertCreated();
        $this->actingAs($this->buyer)->getJson(self::START)->assertJsonPath('data.data.0.unread', 1);
    }

    public function test_read_receipts_do_not_clear_unseen_pages(): void
    {
        $thread = DB::table('conversations')->value('id');
        foreach (range(1, 51) as $index) {
            DB::table('messages')->insert([
                'id' => (string) Str::uuid(), 'conversation_id' => $thread, 'sender_id' => $this->buyer->id,
                'message_type' => 'TEXT', 'content' => (string) $index, 'created_at' => now(),
            ]);
        }
        $page = $this->actingAs($this->owner)->getJson($this->url.'/messages')
            ->assertJsonCount(50, 'data.items')->assertJsonPath('data.more', true)->json('data.items');
        $this->putJson($this->url.'/read', ['through' => $page[49]['id']])->assertOk();
        $this->getJson(self::OWNER)->assertJsonPath('data.data.0.unread', 1);
        $this->getJson($this->url.'/messages?before='.$page[0]['sequence'])
            ->assertJsonCount(1, 'data.items')->assertJsonPath('data.items.0.text', '1')->assertJsonPath('data.items.0.read', false);
    }

    public function test_files_are_private_and_scoped_to_each_conversation(): void
    {
        $image = UploadedFile::fake()->createWithContent('a.png', base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+aX7sAAAAASUVORK5CYII='));
        $this->postJson($this->url.'/attachments', ['file' => $image])->assertCreated();
        $this->postJson($this->url.'/attachments', ['file' => UploadedFile::fake()->create('clip.mp4', 100, 'video/mp4')])->assertCreated();
        $this->postJson($this->url.'/attachments', ['file' => UploadedFile::fake()->createWithContent('bad.png', '<script>alert(1)</script>')])->assertUnprocessable();
        $this->postJson($this->url.'/attachments', ['file' => UploadedFile::fake()->create('big.mp4', 10241, 'video/mp4')])->assertUnprocessable();
        $rows = $this->actingAs($this->owner)->getJson($this->url.'/messages')->assertOk()->json('data.items');
        $this->assertSame(['IMAGE', 'VIDEO'], array_column($rows, 'type'));
        $this->get($rows[0]['file'])->assertOk()->assertHeader('Content-Type', 'image/png');
        $this->get($rows[1]['file'])->assertOk();
        $this->actingAs($this->buyer)->get($rows[0]['file'])->assertOk();
        $this->actingAs($this->customer())->get($rows[0]['file'])->assertNotFound();
        $new = $this->postJson(self::START, ['shopId' => $this->shop])->json('data.id');
        $this->get('/api/chat/conversations/'.$new.'/attachments/'.$rows[0]['id'])->assertNotFound();
        $other = User::factory()->create();
        $other->assignRole('SHOP_OWNER');
        $this->openShop(['owner_user_id' => $other->id]);
        $this->actingAs($other)->getJson(self::OWNER)->assertJsonCount(0, 'data.data');
        $this->getJson($this->url.'/messages')->assertNotFound();
        $this->get($rows[1]['file'])->assertNotFound();
        $this->postJson($this->url.'/messages', ['type' => 'TEXT', 'content' => 'hi'])->assertNotFound();
        $this->putJson($this->url.'/read', ['through' => $rows[0]['id']])->assertNotFound();
        $this->postJson($this->url.'/attachments', ['file' => $image])->assertNotFound();
    }

    public function test_only_visible_products_from_this_shop_are_shared(): void
    {
        $this->product($this->openShop(), 'other');
        $this->getJson(self::OWNER)->assertForbidden();
        $this->postJson($this->url.'/messages', ['type' => 'TEXT', 'content' => ' '])->assertUnprocessable();
        $this->postJson($this->url.'/messages', ['type' => 'PRODUCT', 'content' => 'other'])->assertUnprocessable();
        $this->postJson($this->url.'/messages', ['type' => 'PRODUCT', 'content' => '/products/ao-xanh'])->assertCreated();
        $this->getJson($this->url.'/messages')->assertJsonPath('data.items.0.product.id', $this->productId);
        DB::table('products')->where('id', $this->productId)->update(['status' => 'PENDING']);
        $this->getJson($this->url.'/messages')->assertJsonPath('data.items.0.product', null);
    }
}
