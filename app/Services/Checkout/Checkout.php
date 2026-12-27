<?php

namespace App\Services\Checkout;

use App\Enums\OrderStatus;
use App\Models\Coupon;
use App\Models\User;
use App\Models\UserAddress;
use App\Services\Cart\CartVouchers;
use App\Services\Cart\CustomerCart;
use App\Services\Inventory\Stock;
use App\Services\Vouchers\VoucherMoney;
use App\Services\Vouchers\VoucherRedemption;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Xem trước và đặt đơn COD từ giỏ hàng (SCRUM-91).
 *
 * Giá, tồn và voucher luôn được tính lại ở backend từ dữ liệu hiện tại; client chỉ gửi dòng giỏ đã chọn,
 * địa chỉ, mã voucher theo shop và tổng tiền đã xem để phát hiện thay đổi.
 *
 * @phpstan-import-type CartLine from CustomerCart
 *
 * @phpstan-type CheckoutShop array{shop: array{id: string, name: string, slug: string}, items: list<CartLine>, subtotal: string, voucher: array{code: string, discountAmount: string}|null, voucherError: string|null, discountAmount: string, total: string}
 * @phpstan-type CheckoutPreview array{shops: list<CheckoutShop>, itemCount: int, subtotal: string, discountAmount: string, total: string}
 */
class Checkout
{
    public const PAYMENT_METHOD = 'COD';

    public const INITIAL_STATUS = OrderStatus::Pending->value;

    public function __construct(
        private CustomerCart $cart,
        private CartVouchers $cartVouchers,
        private VoucherRedemption $redemption,
        private Stock $stock,
    ) {}

    /**
     * Tính trước đơn hàng. Voucher không dùng được không làm hỏng cả trang: trả voucherError cho shop đó.
     *
     * @param  list<string>  $itemIds
     * @param  array<string, string>  $coupons  shopId => mã voucher
     * @return CheckoutPreview
     */
    public function preview(User $user, array $itemIds, array $coupons): array
    {
        return $this->calculate($user, $this->selection($user, $itemIds), $coupons, strict: false);
    }

    /**
     * Đặt đơn COD: tạo đơn tổng, đơn con theo shop, giữ hàng, dùng voucher và xóa các dòng đã đặt khỏi giỏ,
     * tất cả trong một transaction. Gửi lại cùng yêu cầu sau khi đã đặt sẽ bị từ chối vì dòng giỏ không còn.
     *
     * @param  list<string>  $itemIds
     * @param  array<string, string>  $coupons  shopId => mã voucher
     * @return array{orderId: string, orderCode: string, subtotal: string, discountAmount: string, total: string, paymentMethod: string}
     */
    public function place(User $user, array $itemIds, string $addressId, array $coupons, ?string $expectedTotal): array
    {
        return DB::transaction(function () use ($user, $itemIds, $addressId, $coupons, $expectedTotal): array {
            // Khóa tài khoản: hai lần bấm đặt hàng chạy lần lượt, lần sau không còn dòng giỏ để đặt.
            $user = User::query()->whereKey($user->getKey())->lockForUpdate()->firstOrFail();

            $address = UserAddress::query()->where('user_id', $user->id)->whereKey($addressId)->first();
            if ($address === null) {
                throw ValidationException::withMessages(['addressId' => 'Vui lòng chọn địa chỉ nhận hàng trong sổ địa chỉ của bạn.']);
            }

            $preview = $this->calculate($user, $this->selection($user, $itemIds), $coupons, strict: true);
            if ($expectedTotal !== null && VoucherMoney::cents($expectedTotal) !== VoucherMoney::cents($preview['total'])) {
                throw $this->totalChanged();
            }

            $now = now();
            $paymentId = (string) Str::uuid();
            $orderId = (string) Str::uuid();
            $addressCopy = (string) Str::uuid();
            DB::table('payments')->insert(['id' => $paymentId, 'payment_method' => self::PAYMENT_METHOD, 'created_at' => $now, 'updated_at' => $now]);
            DB::table('orders')->insert([
                'id' => $orderId, 'user_id' => $user->id, 'payment_id' => $paymentId, 'order_code' => $this->orderCode(),
                'payment_status' => 'PENDING', 'created_at' => $now, 'updated_at' => $now,
            ]);
            // Chụp lại địa chỉ lúc đặt: sửa sổ địa chỉ sau này không đổi địa chỉ của đơn.
            DB::table('orderaddresses')->insert([
                'id' => $addressCopy, 'is_default' => $address->is_default, 'recipient_name' => $address->recipient_name,
                'recipient_phone' => $address->recipient_phone, 'recipient_city' => $address->province_city,
                'ward' => $address->ward, 'address_detail' => $address->address_detail,
            ]);

            $discountTotal = 0;
            foreach ($preview['shops'] as $shop) {
                $discountTotal += $this->placeSuborder($user, $orderId, $addressCopy, $shop, $coupons[$shop['shop']['id']] ?? null);
            }

            $subtotal = VoucherMoney::cents($preview['subtotal']);
            $total = $subtotal - $discountTotal;
            // Tiền giảm thật được tính lại lúc ghi nhận lượt dùng voucher; shop có thể vừa sửa voucher sau bước xem lại.
            // So tổng cuối cùng với số khách đã xác nhận: lệch thì ném lỗi để transaction hoàn tác toàn bộ
            // (đơn, giữ hàng, lượt dùng voucher) và khách xác nhận lại.
            if ($expectedTotal !== null && VoucherMoney::cents($expectedTotal) !== $total) {
                throw $this->totalChanged();
            }

            DB::table('orders')->where('id', $orderId)->update([
                'subtotal' => VoucherMoney::decimal($subtotal), 'discount_amount' => VoucherMoney::decimal($discountTotal),
                'total_amount' => VoucherMoney::decimal($total),
            ]);
            $this->removeFromCart($itemIds);

            return [
                'orderId' => $orderId,
                'orderCode' => (string) DB::table('orders')->where('id', $orderId)->value('order_code'),
                'subtotal' => VoucherMoney::decimal($subtotal),
                'discountAmount' => VoucherMoney::decimal($discountTotal),
                'total' => VoucherMoney::decimal($total),
                'paymentMethod' => self::PAYMENT_METHOD,
            ];
        }, 5);
    }

    private function totalChanged(): ValidationException
    {
        return ValidationException::withMessages([
            'expectedTotal' => 'Giá, tồn kho hoặc voucher vừa thay đổi. Vui lòng xem lại đơn hàng trước khi đặt.',
        ]);
    }

    /**
     * Dòng giỏ được chọn, gom theo shop. Mọi dòng phải thuộc giỏ của khách và còn mua được.
     *
     * @param  list<string>  $itemIds
     * @return list<array{shop: array{id: string, name: string, slug: string}, items: list<CartLine>}>
     */
    private function selection(User $user, array $itemIds): array
    {
        $wanted = array_flip(array_unique($itemIds));
        if ($wanted === []) {
            throw ValidationException::withMessages(['items' => 'Vui lòng chọn sản phẩm để đặt hàng.']);
        }

        $groups = [];
        $found = 0;
        foreach ($this->cart->show($user)['shops'] as $shop) {
            $items = array_values(array_filter($shop['items'], fn (array $item) => isset($wanted[$item['id']])));
            foreach ($items as $item) {
                if (! $item['purchasable']) {
                    throw ValidationException::withMessages(['items' => "{$item['productName']}: {$item['issueMessage']}"]);
                }
            }
            if ($items !== []) {
                $groups[] = ['shop' => $shop['shop'], 'items' => $items];
                $found += count($items);
            }
        }

        if ($found !== count($wanted)) {
            throw ValidationException::withMessages(['items' => 'Một số sản phẩm không còn trong giỏ hàng. Vui lòng tải lại giỏ hàng.']);
        }

        return $groups;
    }

    /**
     * @param  list<array{shop: array{id: string, name: string, slug: string}, items: list<CartLine>}>  $groups
     * @param  array<string, string>  $coupons
     * @return CheckoutPreview
     */
    private function calculate(User $user, array $groups, array $coupons, bool $strict): array
    {
        $shops = [];
        $subtotal = 0;
        $discount = 0;
        $itemCount = 0;

        foreach ($groups as $group) {
            $shopId = $group['shop']['id'];
            $shopSubtotal = array_sum(array_map(fn (array $item) => VoucherMoney::cents($item['lineTotal']), $group['items']));
            $voucher = null;
            $voucherError = null;
            $code = $coupons[$shopId] ?? null;

            if ($code !== null && $code !== '') {
                try {
                    if ($user->coupon_restricted) {
                        throw ValidationException::withMessages(['coupon' => 'Tài khoản đang bị hạn chế sử dụng voucher. Hãy bỏ mã để tiếp tục đặt hàng.']);
                    }
                    $quote = $this->cartVouchers->quoteCode($shopId, $code, VoucherMoney::decimal($shopSubtotal));
                    $voucher = ['code' => $quote['coupon']->code, 'discountAmount' => $quote['discount']];
                } catch (ValidationException $e) {
                    $voucherError = (string) collect($e->errors())->flatten()->first();
                    if ($strict) {
                        throw ValidationException::withMessages(["coupons.$shopId" => "{$group['shop']['name']}: $voucherError"]);
                    }
                }
            }

            $shopDiscount = $voucher === null ? 0 : VoucherMoney::cents($voucher['discountAmount']);
            $shops[] = [
                'shop' => $group['shop'],
                'items' => $group['items'],
                'subtotal' => VoucherMoney::decimal($shopSubtotal),
                'voucher' => $voucher,
                'voucherError' => $voucherError,
                'discountAmount' => VoucherMoney::decimal($shopDiscount),
                'total' => VoucherMoney::decimal($shopSubtotal - $shopDiscount),
            ];
            $subtotal += $shopSubtotal;
            $discount += $shopDiscount;
            $itemCount += array_sum(array_column($group['items'], 'quantity'));
        }

        return [
            'shops' => $shops,
            'itemCount' => $itemCount,
            'subtotal' => VoucherMoney::decimal($subtotal),
            'discountAmount' => VoucherMoney::decimal($discount),
            'total' => VoucherMoney::decimal($subtotal - $discount),
        ];
    }

    /**
     * Tạo đơn con của một shop: dòng hàng, giữ tồn, voucher, phân bổ giảm giá và lịch sử trạng thái.
     *
     * @param  CheckoutShop  $shop
     * @return int số xu được giảm
     */
    private function placeSuborder(User $user, string $orderId, string $addressId, array $shop, ?string $code): int
    {
        $now = now();
        $suborderId = (string) Str::uuid();
        $subtotal = VoucherMoney::cents($shop['subtotal']);
        DB::table('suborders')->insert([
            'id' => $suborderId, 'order_id' => $orderId, 'shop_id' => $shop['shop']['id'], 'order_address_id' => $addressId,
            'status' => self::INITIAL_STATUS, 'subtotal' => VoucherMoney::decimal($subtotal), 'created_at' => $now, 'updated_at' => $now,
        ]);

        $lines = [];
        foreach ($shop['items'] as $item) {
            try {
                $this->stock->reserveForCheckout($item['variantId'], $item['quantity'], $user);
            } catch (ValidationException) {
                throw ValidationException::withMessages(['items' => "{$item['productName']}: không đủ hàng để đặt, vui lòng giảm số lượng."]);
            }
            $lines[] = ['id' => (string) Str::uuid(), 'item' => $item, 'total' => VoucherMoney::cents($item['lineTotal'])];
        }

        $discount = 0;
        if ($shop['voucher'] !== null && $code !== null) {
            /** @var Coupon $coupon */
            $coupon = Coupon::query()->where('scope', 'SHOP')->where('shop_id', $shop['shop']['id'])
                ->where('code', $shop['voucher']['code'])->firstOrFail();
            try {
                $discount = VoucherMoney::cents($this->redemption->redeemForCheckout(
                    $coupon->id, $shop['shop']['id'], $user, $orderId, $suborderId, VoucherMoney::decimal($subtotal),
                ));
            } catch (ValidationException $e) {
                throw ValidationException::withMessages(["coupons.{$shop['shop']['id']}" => $shop['shop']['name'].': '.collect($e->errors())->flatten()->first()]);
            }
            DB::table('ordercouponallocations')->insert([
                'id' => (string) Str::uuid(), 'coupon_id' => $coupon->id, 'order_id' => $orderId, 'suborder_id' => $suborderId,
                'discount_amount' => VoucherMoney::decimal($discount), 'created_at' => $now,
            ]);
        }

        $allocations = self::allocate($discount, array_column($lines, 'total'));
        foreach ($lines as $index => $line) {
            $originalPrice = $line['item']['comparePrice'];
            DB::table('orderdetails')->insert([
                'id' => $line['id'], 'suborder_id' => $suborderId, 'variant_id' => $line['item']['variantId'],
                'product_name' => $line['item']['productName'], 'price' => $line['item']['price'], 'quantity' => $line['item']['quantity'],
                'variant_options' => json_encode($line['item']['options'], JSON_THROW_ON_ERROR),
                'original_price' => $originalPrice !== null && VoucherMoney::cents($originalPrice) > VoucherMoney::cents($line['item']['price'])
                    ? $originalPrice : null,
                'discount_amount' => VoucherMoney::decimal($allocations[$index]),
                'total_amount' => VoucherMoney::decimal($line['total'] - $allocations[$index]),
            ]);
        }

        DB::table('suborders')->where('id', $suborderId)->update([
            'discount_amount' => VoucherMoney::decimal($discount), 'total_amount' => VoucherMoney::decimal($subtotal - $discount),
        ]);
        DB::table('orderstatushistories')->insert([
            'id' => (string) Str::uuid(), 'suborder_id' => $suborderId, 'old_status' => null, 'new_status' => self::INITIAL_STATUS,
            'changed_by' => $user->id, 'note' => 'Khách đặt hàng (COD).', 'created_at' => $now,
        ]);

        return $discount;
    }

    /**
     * Chia tiền giảm của đơn con xuống từng dòng theo tỷ lệ thành tiền (phương pháp phần dư lớn nhất),
     * để tổng các dòng luôn đúng bằng tiền giảm, không lệch 1 xu.
     *
     * @param  list<int>  $totals  thành tiền từng dòng, tính bằng xu
     * @return list<int>
     */
    public static function allocate(int $discount, array $totals): array
    {
        $sum = array_sum($totals);
        if ($discount <= 0 || $sum <= 0) {
            return array_fill(0, count($totals), 0);
        }
        // Tiền giảm không vượt tiền hàng (điều kiện để mulDiv không tràn số).
        $discount = min($discount, $sum);

        $shares = [];
        $remainders = [];
        foreach ($totals as $index => $total) {
            [$shares[$index], $remainders[$index]] = self::mulDiv($discount, $total, $sum);
        }
        arsort($remainders);
        $left = $discount - array_sum($shares);
        foreach (array_keys($remainders) as $index) {
            if ($left-- <= 0) {
                break;
            }
            $shares[$index]++;
        }

        return array_values($shares);
    }

    /**
     * Thương và số dư của ($a * $b) / $c mà không tính tích $a * $b: tích có thể vượt giới hạn số nguyên 64 bit
     * (dòng 60 triệu ₫ giảm 50% = 6e9 xu × 3e9 xu). Nhân kiểu "nhân đôi rồi cộng" theo từng bit của $b,
     * luôn giữ số dư nhỏ hơn $c nên mọi giá trị trung gian đều nhỏ hơn 2 * $c.
     * Điều kiện: 0 <= $a <= $c, $b >= 0 và $c < 2^62 (số tiền theo xu luôn nhỏ hơn nhiều).
     *
     * @return array{0: int, 1: int}
     */
    private static function mulDiv(int $a, int $b, int $c): array
    {
        $quotient = 0;
        $remainder = 0;
        for ($bit = 62; $bit >= 0; $bit--) {
            $quotient *= 2;
            $remainder *= 2;
            if ($remainder >= $c) {
                $quotient++;
                $remainder -= $c;
            }
            if ((($b >> $bit) & 1) === 1) {
                $remainder += $a;
                if ($remainder >= $c) {
                    $quotient++;
                    $remainder -= $c;
                }
            }
        }

        return [$quotient, $remainder];
    }

    /** @param list<string> $itemIds */
    private function removeFromCart(array $itemIds): void
    {
        $subcarts = DB::table('cartdetails')->whereIn('id', $itemIds)->distinct()->pluck('subcart_id');
        DB::table('cartdetails')->whereIn('id', $itemIds)->delete();
        DB::table('subcarts')->whereIn('id', $subcarts)
            ->whereNotExists(fn ($query) => $query->selectRaw('1')->from('cartdetails')->whereColumn('cartdetails.subcart_id', 'subcarts.id'))
            ->delete();
    }

    /** Mã đơn dễ đọc, ví dụ DH261218-7K2QXM; thử lại nếu trùng. */
    private function orderCode(): string
    {
        do {
            $code = 'DH'.now()->format('ymd').'-'.Str::upper(Str::random(6));
        } while (DB::table('orders')->where('order_code', $code)->exists());

        return $code;
    }
}
