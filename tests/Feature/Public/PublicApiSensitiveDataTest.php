<?php

namespace Tests\Feature\Public;

use App\Models\Shop;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Feature\Public\Concerns\BuildsPublicCatalog;
use Tests\TestCase;

/**
 * Response công khai không được lộ dữ liệu nhạy cảm của users, shops, product_variants, inventories (SCRUM-73, nhóm E).
 *
 * Mỗi giá trị nhạy cảm được gán một "dấu" dễ nhận ra; test tìm dấu đó và tên cột trong toàn bộ chuỗi JSON,
 * nên bắt được cả rò rỉ qua quan hệ lồng nhau, không chỉ ở một đường dẫn cố định.
 */
class PublicApiSensitiveDataTest extends TestCase
{
    use BuildsPublicCatalog;
    use RefreshDatabase;

    private const OWNER_EMAIL = 'chu-shop-bi-mat@example.test';

    private const SHOP_EMAIL = 'lien-he-bi-mat@example.test';

    private const SHOP_PHONE = '0987000111';

    private const COST_PRICE = '43210.98';

    /** sold_quantity, low_stock_threshold của tồn kho. */
    private const INVENTORY_SECRETS = ['9173', '4242'];

    /** Tên khóa không được xuất hiện ở bất kỳ cấp nào của JSON, cả snake_case lẫn camelCase. */
    private const FORBIDDEN_KEYS = [
        'password', 'email', 'remember_token', 'rememberToken', 'phone',
        'owner_user_id', 'ownerUserId', 'owner',
        'cost_price', 'costPrice',
        'reserved_quantity', 'reservedQuantity', 'sold_quantity', 'soldQuantity',
        'low_stock_threshold', 'lowStockThreshold',
        'address', 'address_detail', 'addressDetail', 'address_ward', 'addressWard',
    ];

    private string $passwordHash;

    private string $rememberToken;

    protected function setUp(): void
    {
        parent::setUp();
        $owner = User::factory()->create(['email' => self::OWNER_EMAIL]);
        $this->passwordHash = $owner->password;
        $this->rememberToken = $owner->remember_token;
        $shop = Shop::factory()->active()->for($owner, 'owner')->create([
            'slug' => 'shop-mo', 'email' => self::SHOP_EMAIL, 'phone' => self::SHOP_PHONE,
            'address_detail' => '99 Ngõ Bí Mật', 'address_ward' => 'Phường Kín',
        ]);
        $category = $this->category('ao');
        $brand = $this->brand('sen');
        $product = $this->product($shop, 'sp', ['category_id' => $category, 'brand_id' => $brand, 'is_featured' => true],
            [['price' => 100, 'cost_price' => self::COST_PRICE]]);
        $variant = DB::table('product_variants')->where('product_id', $product)->value('id');
        $this->insertRow('inventories', [
            'variant_id' => $variant, 'quantity' => 50, 'reserved_quantity' => 17, 'sold_quantity' => (int) self::INVENTORY_SECRETS[0], 'low_stock_threshold' => (int) self::INVENTORY_SECRETS[1],
        ]);
    }

    /** @return array<string, array{0: string}> */
    public static function endpoints(): array
    {
        $uris = [...self::publicEndpoints(), 'shops/shop-mo', 'products?shop=shop-mo', 'products?category=ao', 'products?brand=sen', 'products?featured=1',
            'products/sp', 'products/sp/related'];

        return array_combine($uris, array_map(fn (string $uri) => [$uri], $uris));
    }

    #[DataProvider('endpoints')]
    public function test_response_does_not_leak_sensitive_values(string $uri): void
    {
        $response = $this->api($uri)->assertOk();
        // Mã hóa lại không escape để tìm được cả chuỗi có dấu và có "/" (như hash mật khẩu).
        $json = json_encode($response->json(), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

        foreach ([self::OWNER_EMAIL, self::SHOP_EMAIL, self::SHOP_PHONE, self::COST_PRICE, $this->passwordHash,
            $this->rememberToken, 'Ngõ Bí Mật', 'Phường Kín'] as $secret) {
            $this->assertStringNotContainsString($secret, $json, "$uri lộ giá trị $secret");
        }
        // sold_quantity và low_stock_threshold chỉ tìm dạng số đứng riêng: UUID ngẫu nhiên có thể tình cờ
        // chứa "4242" (vd. ...-fc58-4242-9316-...) làm test lỗi chập chờn. Ký tự hex, "-" hay "." ở hai bên
        // nghĩa là chuỗi nằm trong UUID/số khác; rò rỉ thật ("lowStockThreshold":4242 hay "4242") vẫn bị bắt.
        foreach (self::INVENTORY_SECRETS as $secret) {
            $this->assertDoesNotMatchRegularExpression("/(?<![0-9a-f.-])$secret(?![0-9a-f.-])/i", $json, "$uri lộ giá trị $secret");
        }
        $leaked = array_intersect(self::FORBIDDEN_KEYS, $this->keys($response->json()));
        $this->assertSame([], array_values($leaked), "$uri lộ trường: ".implode(', ', $leaked));
    }

    public function test_available_stock_is_the_only_inventory_figure_exposed(): void
    {
        // 50 - 17 giữ chỗ = 33; không lộ riêng số giữ chỗ, đã bán hay ngưỡng cảnh báo.
        $item = $this->api('products')->assertOk()->json('data.items.0');

        $this->assertSame(33, $item['availableStock']);
        $this->assertSame(['id', 'name', 'slug'], array_keys($item['shop']));
    }

    /**
     * Mọi khóa của mảng kết hợp ở mọi cấp.
     *
     * @return list<string>
     */
    private function keys(mixed $data): array
    {
        if (! is_array($data)) {
            return [];
        }
        $keys = array_is_list($data) ? [] : array_map('strval', array_keys($data));
        foreach ($data as $value) {
            $keys = [...$keys, ...$this->keys($value)];
        }

        return array_values(array_unique($keys));
    }
}
