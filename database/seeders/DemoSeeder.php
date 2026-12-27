<?php

namespace Database\Seeders;

use App\Enums\OrderStatus;
use App\Enums\ShopStatus;
use App\Models\Coupon;
use App\Models\Shop;
use App\Models\User;
use App\Models\UserAddress;
use App\Services\Cart\CustomerCart;
use App\Services\Checkout\Checkout;
use App\Services\Inventory\Stock;
use App\Services\Orders\CustomerOrders;
use App\Services\Orders\ShopOrders;
use App\Services\Reviews\ProductReviews;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Dữ liệu demo đầy đủ cho buổi bảo vệ (SCRUM-47): tài khoản 3 vai trò, 2 shop đang bán, shop và sản phẩm chờ duyệt,
 * sản phẩm nhiều biến thể có ảnh theo màu, voucher, giỏ hàng, đơn hàng ở mọi trạng thái và đánh giá sản phẩm.
 *
 * php artisan db:seed --class=DemoSeeder
 *
 * Kịch bản demo đi kèm: HUONG-DAN-DEMO.md. Mọi tài khoản dùng mật khẩu "password" (giống UserFactory).
 * Đơn hàng và đánh giá được tạo qua chính các service giỏ hàng, checkout, xử lý đơn của shop, đơn của khách và đánh giá,
 * nên tồn kho, voucher, lịch sử đơn, thông báo và số sao luôn khớp. Chạy lại không tạo trùng. Không chạy trên production.
 */
class DemoSeeder extends Seeder
{
    public const ADMIN_EMAIL = 'admin@kala.local';

    public const CUSTOMER_EMAIL = 'khach@kala.local';

    public const CLOTH_OWNER_EMAIL = 'shop-vai@kala.local';

    public const APPLICANT_EMAIL = 'ung-vien@kala.local';

    /**
     * Khách đã mua, nhận hàng và đánh giá: email, tên, số ngày trước lúc đặt, các dòng
     * [slug của sản phẩm một biến thể hoặc SKU, số lượng, số sao, nhận xét]. Mọi sản phẩm đang bán đều có
     * đánh giá thật, nên số sao ở đầu trang sản phẩm khớp với mục đánh giá thay vì con số mẫu của StorefrontDemoSeeder.
     */
    public const REVIEWERS = [
        ['minh-anh@kala.local', 'Lê Minh Anh', 12, [
            ['samsung-galaxy-a56-5g', 1, 5, 'Máy mượt, pin dùng gần hai ngày mới phải sạc. Shop gói hàng rất kỹ.'],
            ['serum-vitamin-c-30ml', 1, 4, 'Thấm nhanh, không bết. Dùng một tuần thấy da sáng hơn, sẽ mua lại.'],
            ['AO-THUN-COTTON-KALA-DEN-M', 1, 5, 'Vải dày, mặc mát, form chuẩn. Giặt ba lần chưa thấy phai màu.'],
        ]],
        ['thu-ha@kala.local', 'Phạm Thu Hà', 11, [
            ['apple-iphone-16-128gb', 1, 5, 'Hàng chính hãng, còn nguyên seal. Shop tư vấn nhiệt tình.'],
            ['kem-chong-nang-spf50', 2, 4, 'Kem nhẹ, không bóng dầu nhưng bôi nhiều thì hơi để lại vệt trắng.'],
            ['son-moi-matte-do', 1, 3, 'Màu đẹp nhưng hơi khô môi, nên dưỡng trước khi đánh.'],
            ['KHAN-LUA-TO-TAM-DO-DO', 1, 5, 'Lụa mềm, màu đỏ đô rất sang. Mua làm quà tặng mẹ, mẹ rất thích.'],
        ]],
        ['gia-bao@kala.local', 'Hoàng Gia Bảo', 10, [
            ['laptop-asus-vivobook-15', 1, 4, 'Máy nhẹ, màn hình đẹp, làm văn phòng và học online ổn. Loa hơi nhỏ.'],
            ['samsung-galaxy-a56-5g', 1, 4, null],
            ['serum-vitamin-c-30ml', 1, 5, 'Đã dùng hết chai thứ hai, rất hợp da dầu.'],
            ['AO-THUN-COTTON-KALA-TRANG-L', 1, 2, 'Áo trắng hơi mỏng, nhìn thấy bên trong. Size L rộng hơn bảng size.'],
        ]],
        ['ngoc-lan@kala.local', 'Vũ Ngọc Lan', 9, [
            ['apple-iphone-16-128gb', 1, 4, 'Máy đẹp, camera chụp đêm tốt. Giao sớm hơn dự kiến một ngày.'],
            ['kem-chong-nang-spf50', 1, 5, 'Đi biển ba ngày không bị cháy nắng, ra mồ hôi kem cũng không trôi.'],
            ['son-moi-matte-do', 1, 4, null],
            ['KHAN-LUA-TO-TAM-DO-DO', 1, 5, null],
        ]],
    ];

    /** Lượt "Hữu ích": [người viết, sản phẩm, những người thích]. */
    private const LIKES = [
        ['minh-anh@kala.local', 'samsung-galaxy-a56-5g', ['thu-ha@kala.local', 'gia-bao@kala.local', self::CUSTOMER_EMAIL]],
        ['gia-bao@kala.local', 'laptop-asus-vivobook-15', ['minh-anh@kala.local', 'ngoc-lan@kala.local']],
        ['ngoc-lan@kala.local', 'kem-chong-nang-spf50', ['thu-ha@kala.local']],
        ['gia-bao@kala.local', 'AO-THUN-COTTON-KALA-TRANG-L', ['minh-anh@kala.local']],
    ];

    /** Shop đã trả lời: [người viết, sản phẩm, nội dung]. Các đánh giá còn lại để chủ shop trả lời trong buổi demo. */
    private const REPLIES = [
        ['thu-ha@kala.local', 'son-moi-matte-do',
            'Cảm ơn chị đã góp ý. Chị thoa son dưỡng trước khoảng 5 phút thì son lên màu mịn và đỡ khô hơn ạ.'],
        ['gia-bao@kala.local', 'AO-THUN-COTTON-KALA-TRANG-L',
            'Xưởng xin lỗi anh vì áo chưa vừa ý. Anh nhắn shop để được đổi size hoặc đổi sang áo màu đen dày hơn nhé.'],
    ];

    private const PROVINCE = 'Thành phố Hà Nội';

    /** Màu demo theo giá trị thuộc tính, dùng để vẽ ảnh biến thể. */
    private const COLORS = ['Trắng' => [236, 240, 245], 'Đen' => [38, 38, 46], 'Đỏ đô' => [128, 24, 40]];

    /** Mốc "bây giờ" của lần seed; đơn và đánh giá được lùi ngày tính từ mốc này. */
    private CarbonImmutable $startedAt;

    public function __construct(
        private Stock $stock,
        private CustomerCart $cart,
        private Checkout $checkout,
        private CustomerOrders $orders,
        private ShopOrders $shopOrders,
        private ProductReviews $reviews,
    ) {}

    public function run(): void
    {
        if (app()->isProduction()) {
            $this->command?->warn('Bỏ qua dữ liệu demo trên production.');

            return;
        }

        $this->startedAt = CarbonImmutable::now();
        $this->call([RoleSeeder::class, StorefrontDemoSeeder::class]);

        [$customer, $kala, $cloth] = DB::transaction(function (): array {
            $this->account(self::ADMIN_EMAIL, 'Quản trị Kala', ['ADMIN']);
            $kala = Shop::query()->whereHas('owner', fn ($q) => $q->where('email', StorefrontDemoSeeder::OWNER_EMAIL))->firstOrFail();
            // StorefrontDemoSeeder ghi "Hà Nội"; dùng tên đầy đủ như sổ địa chỉ, nếu không bộ lọc địa chỉ hiện hai dòng cho một thành phố.
            Shop::query()->whereKey($kala->id)->where('address_province', 'Hà Nội')->update(['address_province' => self::PROVINCE]);

            $clothOwner = $this->account(self::CLOTH_OWNER_EMAIL, 'Chủ Xưởng Vải', ['CUSTOMER', 'SHOP_OWNER']);
            $cloth = $this->shop($clothOwner, 'Xưởng Vải Hà Nội', ShopStatus::Active);
            $category = $this->clothingCategory();
            $this->clothProducts($cloth, $clothOwner, $category);

            // Hồ sơ mở shop chờ admin duyệt.
            $applicant = $this->account(self::APPLICANT_EMAIL, 'Nguyễn Ứng Viên', ['CUSTOMER']);
            $this->shop($applicant, 'Tiệm Gốm Bát Tràng', ShopStatus::Pending);

            $this->vouchers($kala, $cloth);

            $customer = $this->account(self::CUSTOMER_EMAIL, 'Trần Khách Hàng', ['CUSTOMER']);
            $this->address($customer, '0901234567', '144 Xuân Thủy');
            foreach (self::REVIEWERS as $index => [$email, $name]) {
                $this->address($this->account($email, $name, ['CUSTOMER']), sprintf('09120000%02d', $index + 1), ($index + 10).' Trần Thái Tông');
            }

            return [$customer, $kala, $cloth];
        });

        // Tài khoản đã có đơn nghĩa là đã seed trước đó: không đặt thêm. Vì vậy đơn, giao hàng, đánh giá, lượt hữu ích và
        // phản hồi nằm chung một transaction: lỗi ở bước nào thì không còn đơn nào được lưu, chạy lại là tạo đủ từ đầu.
        DB::transaction(function () use ($customer, $kala, $cloth): void {
            $this->reviewerActivity();
            if (! $this->hasOrders($customer)) {
                $this->customerActivity($customer, $kala, $cloth);
            }
        });
    }

    /** @param list<string> $roles */
    private function account(string $email, string $name, array $roles): User
    {
        $user = User::query()->firstWhere('email', $email) ?? User::factory()->create(['name' => $name, 'email' => $email]);
        foreach ($roles as $role) {
            $user->assignRole($role);
        }

        return $user;
    }

    private function address(User $user, string $phone, string $detail): void
    {
        if (UserAddress::query()->where('user_id', $user->id)->exists()) {
            return;
        }

        $user->addresses()->forceCreate([
            'user_id' => $user->id, 'recipient_name' => $user->name, 'recipient_phone' => $phone,
            'province_city' => self::PROVINCE, 'province_code' => '01', 'ward' => 'Phường Cầu Giấy', 'ward_code' => '00166',
            'address_detail' => $detail, 'is_default' => true,
        ]);
    }

    private function shop(User $owner, string $name, ShopStatus $status): Shop
    {
        return Shop::query()->firstWhere('owner_user_id', $owner->id) ?? Shop::query()->create([
            'owner_user_id' => $owner->id, 'shop_name' => $name, 'email' => $owner->email, 'phone' => '0987654321',
            'address_province' => self::PROVINCE, 'address_ward' => 'Phường Hoàn Kiếm', 'address_detail' => '12 Hàng Gai',
            'address' => '12 Hàng Gai, Phường Hoàn Kiếm, Thành phố Hà Nội', 'status' => $status,
        ]);
    }

    private function clothingCategory(): string
    {
        $root = DB::table('categories')->where('slug', 'thoi-trang')->value('id');
        if ($root === null) {
            $root = (string) Str::uuid();
            DB::table('categories')->insert(['id' => $root, 'name' => 'Thời trang', 'slug' => 'thoi-trang', 'status' => 'ACTIVE',
                'sort_order' => 9, 'created_at' => now(), 'updated_at' => now()]);
        }
        $child = DB::table('categories')->where('slug', 'ao-va-phu-kien')->value('id');
        if ($child === null) {
            $child = (string) Str::uuid();
            DB::table('categories')->insert(['id' => $child, 'parent_id' => $root, 'name' => 'Áo và phụ kiện', 'slug' => 'ao-va-phu-kien',
                'status' => 'ACTIVE', 'sort_order' => 0, 'created_at' => now(), 'updated_at' => now()]);
        }

        return (string) $child;
    }

    private function clothProducts(Shop $shop, User $owner, string $category): void
    {
        // Áo nhiều biến thể: chọn màu thì đổi ảnh; Đen-L sắp hết hàng để demo cảnh báo tồn thấp.
        $this->product($shop, $owner, $category, 'Áo thun cotton Kala', 'ao-thun-cotton-kala',
            "Áo thun 100% cotton, dày dặn, không xù lông.\nGiặt máy ở 30°C, không dùng thuốc tẩy.",
            ['Màu' => ['Trắng', 'Đen'], 'Size' => ['M', 'L']],
            [
                [['Trắng', 'M'], 149000, 199000, 30], [['Trắng', 'L'], 149000, 199000, 25],
                [['Đen', 'M'], 159000, null, 20], [['Đen', 'L'], 159000, null, 3],
            ], featured: true, lowStock: ['Đen', 'L']);
        $this->product($shop, $owner, $category, 'Khăn lụa tơ tằm', 'khan-lua-to-tam',
            'Khăn lụa tơ tằm dệt thủ công, kích thước 90 x 90 cm.', ['Màu' => ['Đỏ đô']], [[['Đỏ đô'], 250000, 320000, 15]]);
        // Sản phẩm mới gửi duyệt: admin duyệt ở trang "Duyệt sản phẩm".
        $this->product($shop, $owner, $category, 'Áo khoác gió hai lớp', 'ao-khoac-gio-hai-lop',
            'Áo khoác gió chống nước nhẹ, có mũ.', ['Size' => ['M', 'L']], [[['M'], 390000, null, 10], [['L'], 390000, null, 10]],
            status: 'PENDING');
    }

    /**
     * Tạo sản phẩm theo đúng cấu trúc ProductVariants::sync tạo ra (thuộc tính, giá trị, khóa tổ hợp) và tồn kho đầu kỳ.
     *
     * @param  array<string, list<string>>  $options
     * @param  list<array{0: list<string>, 1: int, 2: int|null, 3: int}>  $variants  giá trị, giá, giá gốc, tồn
     * @param  list<string>|null  $lowStock  giá trị của biến thể đặt ngưỡng cảnh báo tồn thấp
     */
    private function product(Shop $shop, User $owner, string $category, string $name, string $slug, string $description,
        array $options, array $variants, bool $featured = false, ?array $lowStock = null, string $status = 'ACTIVE'): void
    {
        if (DB::table('products')->where('slug', $slug)->exists()) {
            return;
        }

        $product = (string) Str::uuid();
        DB::table('products')->insert([
            'id' => $product, 'shop_id' => $shop->id, 'category_id' => $category, 'name' => $name, 'slug' => $slug,
            'description' => $description, 'status' => $status, 'is_featured' => $featured, 'created_at' => now(), 'updated_at' => now(),
        ]);

        $valueIds = [];
        $position = 0;
        foreach ($options as $option => $values) {
            $optionId = (string) Str::uuid();
            DB::table('product_options')->insert(['id' => $optionId, 'product_id' => $product, 'name' => $option, 'sort_order' => $position]);
            foreach ($values as $sort => $value) {
                $valueIds[$option][$value] = (string) Str::uuid();
                DB::table('product_option_values')->insert([
                    'id' => $valueIds[$option][$value], 'product_option_id' => $optionId, 'value' => $value, 'sort_order' => $sort,
                ]);
            }
            $position++;
        }

        // Ảnh theo màu (ảnh đầu là ảnh đại diện); sản phẩm không có màu thì không có ảnh.
        $media = [];
        foreach ($options['Màu'] ?? [] as $sort => $color) {
            $media[$color] = $this->colorImage($product, $color, $sort);
        }
        if ($media !== []) {
            DB::table('products')->where('id', $product)->update(['thumbnail_url' => route('product-media', reset($media), false)]);
        }

        $names = array_keys($options);
        foreach ($variants as [$values, $price, $compare, $quantity]) {
            $selection = [];
            foreach ($names as $index => $option) {
                $selection[mb_strtolower($option)] = mb_strtolower($values[$index]);
            }
            ksort($selection, SORT_STRING);
            $variant = (string) Str::uuid();
            $color = array_search('Màu', $names, true);
            DB::table('product_variants')->insert([
                'id' => $variant, 'product_id' => $product, 'sku' => Str::upper(Str::slug($slug.'-'.implode('-', $values))),
                'price' => $price, 'compare_price' => $compare, 'status' => 'ACTIVE',
                'combination_key' => hash('sha256', json_encode($selection, JSON_THROW_ON_ERROR)),
                'primary_media_id' => $color === false ? null : ($media[$values[$color]] ?? null),
                'created_at' => now(), 'updated_at' => now(),
            ]);
            foreach ($names as $index => $option) {
                DB::table('variant_option_values')->insert(['variant_id' => $variant, 'option_value_id' => $valueIds[$option][$values[$index]]]);
            }
            $this->stock->initialize($variant, $quantity, $owner, fromImport: false);
            if ($values === $lowStock) {
                DB::table('inventories')->where('variant_id', $variant)->update(['low_stock_threshold' => 5]);
            }
        }
    }

    /** Ảnh PNG một màu, lưu như ảnh sản phẩm tải lên (disk local, phục vụ qua /product-media/{id}). */
    private function colorImage(string $product, string $color, int $sort): string
    {
        [$r, $g, $b] = self::COLORS[$color] ?? [120, 120, 120];
        $path = "products/$product/demo-$sort.png";
        // put() trả false khi ghi thất bại. Báo lỗi để transaction hoàn tác cả sản phẩm; nếu không thì ảnh hỏng còn mãi,
        // vì lần chạy sau thấy sản phẩm đã có nên bỏ qua.
        if (! Storage::disk('local')->put($path, self::png($r, $g, $b))) {
            throw new RuntimeException("Không ghi được ảnh demo $path. Kiểm tra quyền ghi và dung lượng của storage/app rồi chạy lại.");
        }
        $id = (string) Str::uuid();
        DB::table('product_media')->insert([
            'id' => $id, 'product_id' => $product, 'path' => $path, 'media_type' => 'image',
            'sort_order' => $sort, 'is_cover' => $sort === 0, 'created_at' => now(),
        ]);

        return $id;
    }

    /** PNG 480x480 một màu, tạo bằng zlib (không cần extension GD). */
    private static function png(int $r, int $g, int $b, int $size = 480): string
    {
        $row = "\0".str_repeat(chr($r).chr($g).chr($b), $size);
        $chunk = fn (string $type, string $data) => pack('N', strlen($data)).$type.$data.pack('N', crc32($type.$data));

        return "\x89PNG\r\n\x1a\n".$chunk('IHDR', pack('NNCCCCC', $size, $size, 8, 2, 0, 0, 0))
            .$chunk('IDAT', (string) gzcompress(str_repeat($row, $size))).$chunk('IEND', '');
    }

    private function vouchers(Shop $kala, Shop $cloth): void
    {
        foreach ([
            [$kala, 'GIAM10', ['discount_type' => 'PERCENTAGE', 'discount_value' => 10, 'maximum_discount' => '30000']],
            [$kala, 'DON500K', ['discount_type' => 'FIXED', 'discount_value' => 50000, 'minimum_order' => '500000']],
            [$kala, 'HETHAN', ['discount_type' => 'FIXED', 'discount_value' => 100000, 'end_at' => now()->subDay()]],
            [$cloth, 'VAI20K', ['discount_type' => 'FIXED', 'discount_value' => 20000, 'usage_limit' => 100]],
        ] as [$shop, $code, $attributes]) {
            if (! Coupon::query()->where('code', $code)->exists()) {
                (new Coupon)->forceFill(['shop_id' => $shop->id, 'scope' => 'SHOP', 'code' => $code, 'status' => 'ACTIVE', 'revision' => 1, ...$attributes])->save();
            }
        }
    }

    /**
     * Mỗi khách trong REVIEWERS đặt một đơn ở cả hai shop, shop giao, khách nhận rồi đánh giá từng sản phẩm;
     * sau đó thêm lượt "Hữu ích" và phản hồi của shop cho các đánh giá vừa tạo.
     */
    private function reviewerActivity(): void
    {
        $reviews = [];
        foreach (self::REVIEWERS as [$email, , $daysAgo, $lines]) {
            $user = $this->user($email);
            if ($this->hasOrders($user)) {
                continue;
            }

            $order = $this->place($user, array_map(fn (array $line) => [$line[0], $line[1]], $lines), [], $daysAgo);
            $this->ship($order, $daysAgo - 0.2, $daysAgo - 1);
            $this->receive($user, $order, $daysAgo - 3);
            foreach ($lines as $index => [$product, , $rating, $content]) {
                $reviews["$email|$product"] = $this->review($user, $order, $product, $rating, $content, $daysAgo - 3 - 0.1 * ($index + 1));
            }
        }

        // Chỉ thêm cho đánh giá vừa tạo ở lần chạy này.
        foreach (self::LIKES as [$author, $product, $likers]) {
            $review = $reviews["$author|$product"] ?? null;
            if ($review === null) {
                continue;
            }
            foreach ($likers as $liker) {
                $this->reviews->like($this->user($liker), $review);
            }
        }
        foreach (self::REPLIES as [$author, $product, $content]) {
            $review = $reviews["$author|$product"] ?? null;
            if ($review === null) {
                continue;
            }
            $shop = Shop::query()->whereIn('id', DB::table('productreviews as r')->join('products as p', 'p.id', '=', 'r.product_id')
                ->where('r.id', $review)->select('p.shop_id'))->firstOrFail();
            $this->at(5, fn () => $this->reviews->reply($shop, $review, $content));
        }
    }

    /** Đơn của khách chính ở đủ trạng thái và giỏ hàng còn hàng. */
    private function customerActivity(User $customer, Shop $kala, Shop $cloth): void
    {
        // 1. Đã giao: 2 shop, khách đã nhận, COD đã thanh toán. Áo đã đánh giá; điện thoại để khách đánh giá trong buổi demo.
        $delivered = $this->place($customer, [['samsung-galaxy-a56-5g', 1], ['AO-THUN-COTTON-KALA-TRANG-M', 2]], [], 6);
        $this->ship($delivered, 5.8, 5);
        $this->receive($customer, $delivered, 3);
        $this->review($customer, $delivered, 'AO-THUN-COTTON-KALA-TRANG-M', 5,
            'Mua hai áo mặc đi làm, vải mát và ít nhăn. Sẽ ủng hộ shop tiếp.', 2.9);

        // 2. Đã hủy: có voucher GIAM10, voucher được hoàn lượt.
        $cancelled = $this->place($customer, [['apple-iphone-16-128gb', 1]], [$kala->id => 'GIAM10'], 4);
        $this->at(3.95, fn () => $this->orders->cancel($customer, $this->suborder($cancelled, $kala), 'Đặt nhầm phiên bản, muốn chọn lại'));

        // 3. Đang giao: khách bấm "Đã nhận được hàng" trong buổi demo.
        $shipping = $this->place($customer, [['KHAN-LUA-TO-TAM-DO-DO', 1]], [$cloth->id => 'VAI20K'], 2);
        $this->ship($shipping, 1.8, 1);

        // 4. Đã xác nhận: Kala Store đang chuẩn bị hàng, khách không tự hủy được nữa.
        $confirmed = $this->place($customer, [['son-moi-matte-do', 1]], [], 1);
        $this->shopSetsStatus($confirmed, OrderStatus::Confirmed, 0.8);

        // 5. Chờ xác nhận, 2 shop: khách hủy phần Kala Store, chủ Xưởng Vải xác nhận phần còn lại trong buổi demo.
        $this->place($customer, [['serum-vitamin-c-30ml', 2], ['AO-THUN-COTTON-KALA-DEN-M', 1]], [], 0);

        // Giỏ hàng còn hàng để demo giỏ, voucher và checkout.
        $this->cart->add($customer, $this->variant('kem-chong-nang-spf50'), 2);
        $this->cart->add($customer, $this->variant('AO-THUN-COTTON-KALA-TRANG-L'), 1);
    }

    /**
     * Thêm vào giỏ rồi đặt COD bằng địa chỉ mặc định, như khách bấm trên giao diện.
     *
     * @param  list<array{0: string, 1: int}>  $lines  sản phẩm (slug hoặc SKU), số lượng
     * @param  array<string, string>  $coupons  mã voucher theo shop
     */
    private function place(User $user, array $lines, array $coupons, float $daysAgo): string
    {
        return $this->at($daysAgo, function () use ($user, $lines, $coupons): string {
            $items = [];
            foreach ($lines as [$product, $quantity]) {
                $variant = $this->variant($product);
                $cart = $this->cart->add($user, $variant, $quantity);
                $items[] = collect($cart['shops'])->flatMap(fn (array $shop) => $shop['items'])->firstWhere('variantId', $variant)['id'];
            }
            $address = (string) UserAddress::query()->where('user_id', $user->id)->where('is_default', true)->value('id');

            return $this->checkout->place($user, $items, $address, $coupons, null)['orderId'];
        });
    }

    /** Từng shop trong đơn bấm "Xác nhận đơn" rồi "Bàn giao vận chuyển" (SCRUM-126). */
    private function ship(string $order, float $confirmedDaysAgo, float $shippedDaysAgo): void
    {
        $this->shopSetsStatus($order, OrderStatus::Confirmed, $confirmedDaysAgo);
        $this->shopSetsStatus($order, OrderStatus::Shipping, $shippedDaysAgo);
    }

    /** Từng shop trong đơn chuyển phần của mình sang trạng thái kế tiếp. */
    private function shopSetsStatus(string $order, OrderStatus $status, float $daysAgo): void
    {
        $shops = Shop::query()->with('owner')->whereIn('id', DB::table('suborders')->where('order_id', $order)->select('shop_id'))->get();
        $this->at($daysAgo, function () use ($shops, $order, $status): void {
            foreach ($shops as $shop) {
                $this->shopOrders->changeStatus($shop, $shop->owner, $this->suborder($order, $shop), $status);
            }
        });
    }

    /** Khách bấm "Đã nhận được hàng" cho mọi phần của đơn. */
    private function receive(User $user, string $order, float $daysAgo): void
    {
        $this->at($daysAgo, function () use ($user, $order): void {
            foreach (DB::table('suborders')->where('order_id', $order)->pluck('id') as $suborder) {
                $this->orders->confirmReceived($user, (string) $suborder);
            }
        });
    }

    private function review(User $user, string $order, string $product, int $rating, ?string $content, float $daysAgo): string
    {
        $variant = $this->variant($product);
        $suborder = (string) DB::table('orderdetails as d')->join('suborders as s', 's.id', '=', 'd.suborder_id')
            ->where('s.order_id', $order)->where('d.variant_id', $variant)->value('s.id');

        return $this->at($daysAgo, fn () => $this->reviews->create($user, $suborder, $variant, $rating, $content)['id']);
    }

    /**
     * Chạy như thể đang ở $daysAgo ngày trước mốc seed, để đơn, lịch sử và đánh giá có ngày giờ hợp lý.
     *
     * @template T
     *
     * @param  Closure(): T  $callback
     * @return T
     */
    private function at(float $daysAgo, Closure $callback): mixed
    {
        Carbon::setTestNow($this->startedAt->subMinutes((int) round($daysAgo * 24 * 60)));
        try {
            return $callback();
        } finally {
            Carbon::setTestNow();
        }
    }

    /** Biến thể theo SKU (chữ hoa), hoặc biến thể duy nhất của sản phẩm theo slug (chữ thường). */
    private function variant(string $product): string
    {
        $query = $product === Str::lower($product)
            ? DB::table('product_variants as v')->join('products as p', 'p.id', '=', 'v.product_id')->where('p.slug', $product)
            : DB::table('product_variants as v')->where('v.sku', $product);

        return (string) $query->sole('v.id')->id;
    }

    private function suborder(string $order, Shop $shop): string
    {
        return (string) DB::table('suborders')->where('order_id', $order)->where('shop_id', $shop->id)->value('id');
    }

    private function user(string $email): User
    {
        return User::query()->where('email', $email)->firstOrFail();
    }

    private function hasOrders(User $user): bool
    {
        return DB::table('orders')->where('user_id', $user->id)->exists();
    }
}
