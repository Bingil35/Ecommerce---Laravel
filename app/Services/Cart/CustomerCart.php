<?php

namespace App\Services\Cart;

use App\Models\User;
use App\Services\Catalog\ProductCatalog;
use App\Services\FlashSales\FlashSales;
use App\Services\Vouchers\VoucherMoney;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use stdClass;

/**
 * Giỏ hàng của khách (SCRUM-91).
 *
 * Giỏ chỉ lưu biến thể và số lượng. Giá, tồn và việc còn bán hay không luôn đọc lại từ catalog,
 * nên giỏ không bao giờ hiện giá cũ. Tiền tính bằng số nguyên xu (VoucherMoney) để không lệch làm tròn.
 *
 * @phpstan-type CartLine array{id: string, variantId: string, productId: string, productName: string, productSlug: string, thumbnailUrl: string|null, sku: string, options: list<array{name: string, value: string}>, price: string, comparePrice: string|null, quantity: int, availableStock: int, lineTotal: string, purchasable: bool, issue: string|null, issueMessage: string|null, flashSale?: array<string, mixed>}
 * @phpstan-type CartShop array{shop: array{id: string, name: string, slug: string}, items: list<CartLine>, itemCount: int, subtotal: string}
 * @phpstan-type CartData array{shops: list<CartShop>, itemCount: int, subtotal: string}
 */
class CustomerCart
{
    /** Số lượng tối đa của một dòng giỏ. */
    public const MAX_QUANTITY = 999;

    public function __construct(private ProductCatalog $catalog) {}

    /** @return CartData */
    public function show(User $user): array
    {
        $lines = $this->lines($user);
        $flashes = app(FlashSales::class)->previews(array_values($lines->pluck('variant_id')->unique()->all()));
        $shops = [];
        $itemCount = 0;
        $subtotal = 0;

        foreach ($lines->groupBy('shop_id') as $shopLines) {
            $first = $shopLines->first();
            $items = array_values($shopLines->map(fn (stdClass $line) => $this->present($line, $flashes[(string) $line->variant_id] ?? null))->all());
            $purchasable = array_filter($items, fn (array $item) => $item['purchasable']);
            $shopSubtotal = array_sum(array_map(fn (array $item) => VoucherMoney::cents($item['lineTotal']), $purchasable));
            $shopCount = array_sum(array_column($purchasable, 'quantity'));
            $shops[] = [
                'shop' => ['id' => (string) $first->shop_id, 'name' => (string) $first->shop_name, 'slug' => (string) $first->shop_slug],
                'items' => $items,
                'itemCount' => $shopCount,
                'subtotal' => VoucherMoney::decimal($shopSubtotal),
            ];
            $itemCount += $shopCount;
            $subtotal += $shopSubtotal;
        }

        return ['shops' => $shops, 'itemCount' => $itemCount, 'subtotal' => VoucherMoney::decimal($subtotal)];
    }

    /**
     * Tiền hàng đặt được của một shop trong giỏ (chỉ các dòng còn mua được), dùng để kiểm tra voucher.
     */
    public function shopSubtotal(User $user, string $shopId): string
    {
        foreach ($this->show($user)['shops'] as $shop) {
            if ($shop['shop']['id'] === $shopId) {
                return $shop['subtotal'];
            }
        }

        return '0.00';
    }

    /**
     * Thêm biến thể vào giỏ; đã có thì cộng dồn số lượng.
     *
     * @return CartData
     */
    public function add(User $user, string $variantId, int $quantity): array
    {
        DB::transaction(function () use ($user, $variantId, $quantity): void {
            $this->lockOwner($user);
            $variant = $this->sellableVariant($variantId);

            if ($variant === null) {
                throw ValidationException::withMessages(['variantId' => 'Sản phẩm này hiện không thể mua.']);
            }
            if (DB::table('shops')->where('id', $variant->shop_id)->where('owner_user_id', $user->id)->exists()) {
                throw ValidationException::withMessages(['variantId' => 'Bạn không thể mua sản phẩm của cửa hàng mình.']);
            }

            $subcart = $this->subcart($user, (string) $variant->shop_id);
            $line = DB::table('cartdetails')->where('subcart_id', $subcart)->where('variant_id', $variantId)->first(['id', 'quantity']);
            $inCart = $line === null ? 0 : (int) $line->quantity;
            $this->assertQuantity($inCart + $quantity, $this->available($variant), $inCart);

            if ($line === null) {
                DB::table('cartdetails')->insert([
                    'id' => (string) Str::uuid(), 'subcart_id' => $subcart, 'variant_id' => $variantId,
                    'quantity' => $quantity, 'created_at' => now(), 'updated_at' => now(),
                ]);
            } else {
                DB::table('cartdetails')->where('id', $line->id)->update(['quantity' => $inCart + $quantity, 'updated_at' => now()]);
            }
            $this->touch($user, $subcart);
        });

        return $this->show($user);
    }

    /**
     * Đổi số lượng một dòng. Giảm luôn được phép (để khách tự sửa dòng vượt tồn); tăng phải còn bán và đủ tồn.
     *
     * @return CartData
     */
    public function update(User $user, string $itemId, int $quantity): array
    {
        DB::transaction(function () use ($user, $itemId, $quantity): void {
            $this->lockOwner($user);
            $line = $this->ownedLine($user, $itemId);

            if ($quantity > (int) $line->quantity) {
                $variant = $this->sellableVariant((string) $line->variant_id);
                if ($variant === null) {
                    throw ValidationException::withMessages(['quantity' => 'Sản phẩm này hiện không thể mua, vui lòng xóa khỏi giỏ.']);
                }
                $this->assertQuantity($quantity, $this->available($variant));
            }

            DB::table('cartdetails')->where('id', $line->id)->update(['quantity' => $quantity, 'updated_at' => now()]);
            $this->touch($user, (string) $line->subcart_id);
        });

        return $this->show($user);
    }

    /** @return CartData */
    public function remove(User $user, string $itemId): array
    {
        DB::transaction(function () use ($user, $itemId): void {
            $this->lockOwner($user);
            $line = $this->ownedLine($user, $itemId);
            DB::table('cartdetails')->where('id', $line->id)->delete();

            if (! DB::table('cartdetails')->where('subcart_id', $line->subcart_id)->exists()) {
                DB::table('subcarts')->where('id', $line->subcart_id)->delete();
            }
        });

        return $this->show($user);
    }

    /** Khóa dòng user để các thao tác giỏ của cùng tài khoản chạy lần lượt (giỏ/giỏ con tạo một lần). */
    private function lockOwner(User $user): void
    {
        User::query()->whereKey($user->getKey())->lockForUpdate()->first();
    }

    /** Biến thể còn bán: sản phẩm đạt ProductCatalog::listed(), biến thể ACTIVE và có giá. */
    private function sellableVariant(string $variantId): ?stdClass
    {
        if (! Str::isUuid($variantId)) {
            return null;
        }

        return $this->catalog->listed()
            ->join('product_variants as pv', 'pv.product_id', '=', 'products.id')
            ->leftJoin('inventories as stock', 'stock.variant_id', '=', 'pv.id')
            ->where('pv.id', $variantId)->where('pv.status', 'ACTIVE')->where('pv.price', '>', 0)
            ->first(['pv.id', 'products.shop_id', 'stock.quantity', 'stock.reserved_quantity']);
    }

    private function available(stdClass $row): int
    {
        return max(0, (int) $row->quantity - (int) $row->reserved_quantity);
    }

    private function assertQuantity(int $quantity, int $available, int $inCart = 0): void
    {
        if ($quantity > self::MAX_QUANTITY) {
            throw ValidationException::withMessages(['quantity' => 'Mỗi sản phẩm chỉ đặt tối đa '.self::MAX_QUANTITY.'.']);
        }
        if ($available === 0) {
            throw ValidationException::withMessages(['quantity' => 'Sản phẩm đã hết hàng.']);
        }
        if ($quantity > $available) {
            throw ValidationException::withMessages(['quantity' => $inCart > 0
                ? "Giỏ hàng đã có {$inCart} sản phẩm này; chỉ còn {$available} sản phẩm có thể mua."
                : "Chỉ còn {$available} sản phẩm có thể mua."]);
        }
    }

    private function ownedLine(User $user, string $itemId): stdClass
    {
        $line = ! Str::isUuid($itemId) ? null : DB::table('cartdetails as d')
            ->join('subcarts as s', 's.id', '=', 'd.subcart_id')
            ->join('carts as c', 'c.id', '=', 's.cart_id')
            ->where('d.id', $itemId)->where('c.user_id', $user->id)
            ->first(['d.id', 'd.quantity', 'd.variant_id', 'd.subcart_id']);
        abort_if($line === null, 404, 'Không tìm thấy sản phẩm trong giỏ hàng.');

        return $line;
    }

    /** Giỏ con của shop trong giỏ của khách, tạo giỏ và giỏ con nếu chưa có. */
    private function subcart(User $user, string $shopId): string
    {
        $cart = DB::table('carts')->where('user_id', $user->id)->value('id');
        if ($cart === null) {
            $cart = (string) Str::uuid();
            DB::table('carts')->insert(['id' => $cart, 'user_id' => $user->id, 'created_at' => now(), 'updated_at' => now()]);
        }

        $subcart = DB::table('subcarts')->where('cart_id', $cart)->where('shop_id', $shopId)->value('id');
        if ($subcart === null) {
            $subcart = (string) Str::uuid();
            DB::table('subcarts')->insert(['id' => $subcart, 'cart_id' => $cart, 'shop_id' => $shopId, 'created_at' => now(), 'updated_at' => now()]);
        }

        return (string) $subcart;
    }

    private function touch(User $user, string $subcart): void
    {
        DB::table('subcarts')->where('id', $subcart)->update(['updated_at' => now()]);
        DB::table('carts')->where('user_id', $user->id)->update(['updated_at' => now()]);
    }

    /** @return Collection<int, stdClass> */
    private function lines(User $user): Collection
    {
        $lines = DB::table('cartdetails as d')
            ->join('subcarts as s', 's.id', '=', 'd.subcart_id')
            ->join('carts as c', 'c.id', '=', 's.cart_id')
            ->join('shops as sh', 'sh.id', '=', 's.shop_id')
            ->join('product_variants as pv', 'pv.id', '=', 'd.variant_id')
            ->join('products as p', 'p.id', '=', 'pv.product_id')
            ->leftJoin('inventories as stock', 'stock.variant_id', '=', 'pv.id')
            // Ảnh riêng của biến thể, chỉ khi ảnh đó thuộc đúng sản phẩm (như trang chi tiết).
            ->leftJoin('product_media as vm', function ($join) {
                $join->on('vm.id', '=', 'pv.primary_media_id')->whereColumn('vm.product_id', 'p.id');
            })
            ->where('c.user_id', $user->id)
            ->orderBy('s.created_at')->orderBy('s.id')->orderBy('d.created_at')->orderBy('d.id')
            ->get([
                'd.id', 'd.quantity', 's.shop_id', 'sh.shop_name', 'sh.slug as shop_slug',
                'pv.id as variant_id', 'pv.sku', 'pv.price', 'pv.compare_price', 'pv.status as variant_status',
                'p.id as product_id', 'p.name as product_name', 'p.slug as product_slug', 'p.thumbnail_url',
                'stock.quantity as stock_quantity', 'stock.reserved_quantity', 'vm.id as variant_media_id',
            ]);
        $listed = $this->catalog->listed()->whereIn('products.id', $lines->pluck('product_id')->unique())->pluck('products.id')->flip();
        $options = DB::table('variant_option_values as m')
            ->join('product_option_values as ov', 'ov.id', '=', 'm.option_value_id')
            ->join('product_options as o', 'o.id', '=', 'ov.product_option_id')
            ->whereIn('m.variant_id', $lines->pluck('variant_id'))
            ->orderBy('o.sort_order')->orderBy('o.id')
            ->get(['m.variant_id', 'o.name', 'ov.value'])->groupBy('variant_id');

        return $lines->each(function (stdClass $line) use ($listed, $options): void {
            $line->listed = $listed->has($line->product_id);
            $line->options = $options->get($line->variant_id, collect())
                ->map(fn (stdClass $option) => ['name' => (string) $option->name, 'value' => (string) $option->value])->values()->all();
        });
    }

    /** @param array<string, mixed>|null $flash
     * @return CartLine
     */
    private function present(stdClass $line, ?array $flash): array
    {
        $price = VoucherMoney::cents(number_format((float) $line->price, 2, '.', ''));
        $original = $price;
        if ($flash !== null) {
            $price = VoucherMoney::cents($flash['salePrice']);
        }
        $quantity = (int) $line->quantity;
        $available = max(0, (int) $line->stock_quantity - (int) $line->reserved_quantity);
        if ($flash !== null) {
            $available = min($available, $flash['purchasableQuantity']);
        }
        [$issue, $message] = match (true) {
            ! $line->listed || $line->variant_status !== 'ACTIVE' || $price <= 0 => ['UNAVAILABLE', 'Sản phẩm hiện không bán.'],
            $available === 0 => ['OUT_OF_STOCK', 'Sản phẩm đã hết hàng.'],
            $quantity > $available => ['INSUFFICIENT_STOCK', "Chỉ còn {$available} sản phẩm có thể mua."],
            default => [null, null],
        };

        return [
            ...($flash === null ? [] : ['flashSale' => $flash]),
            'id' => (string) $line->id,
            'variantId' => (string) $line->variant_id,
            'productId' => (string) $line->product_id,
            'productName' => (string) $line->product_name,
            'productSlug' => (string) $line->product_slug,
            'thumbnailUrl' => is_string($line->variant_media_id) ? route('product-media', $line->variant_media_id, false)
                : (is_string($line->thumbnail_url) ? $line->thumbnail_url : null),
            'sku' => (string) $line->sku,
            'options' => $line->options,
            'price' => VoucherMoney::decimal($price),
            'comparePrice' => $flash !== null ? VoucherMoney::decimal($original) : ($line->compare_price === null ? null : number_format((float) $line->compare_price, 2, '.', '')),
            'quantity' => $quantity,
            'availableStock' => $available,
            'lineTotal' => VoucherMoney::decimal($price * $quantity),
            'purchasable' => $issue === null,
            'issue' => $issue,
            'issueMessage' => $message,
        ];
    }
}
