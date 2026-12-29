<?php

namespace App\Services\Checkout;

use App\Enums\OrderStatus;
use App\Models\User;
use App\Models\UserAddress;
use App\Services\Cart\CartVouchers;
use App\Services\Cart\CustomerCart;
use App\Services\Points\PointRedemption;
use App\Services\Vouchers\VoucherMoney;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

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
    ) {}

    /**
     * Tính trước đơn hàng. Voucher không dùng được không làm hỏng cả trang: trả voucherError cho shop đó.
     *
     * @param  list<string>  $itemIds
     * @param  array<string, string>  $coupons  shopId => mã voucher
     * @return CheckoutPreview
     */
    public function preview(User $user, array $itemIds, array $coupons, int $points = 0): array
    {
        return $this->calculate($this->selection($user, $itemIds), $coupons, strict: false, user: $user, points: $points);
    }

    /**
     * Đặt đơn COD: tạo đơn tổng, đơn con theo shop, giữ hàng, dùng voucher và xóa các dòng đã đặt khỏi giỏ,
     * tất cả trong một transaction. Gửi lại cùng yêu cầu sau khi đã đặt sẽ bị từ chối vì dòng giỏ không còn.
     *
     * @param  list<string>  $itemIds
     * @param  array<string, string>  $coupons  shopId => mã voucher
     * @return array{orderId: string, orderCode: string, subtotal: string, discountAmount: string, total: string, paymentMethod: string}
     */
    public function place(User $user, array $itemIds, string $addressId, array $coupons, ?string $expectedTotal, int $points = 0): array
    {
        return DB::transaction(function () use ($user, $itemIds, $addressId, $coupons, $expectedTotal, $points): array {
            \App\Services\Orders\Checkout::lockBuyer($user->id);
            if (! UserAddress::query()->where('user_id', $user->id)->whereKey($addressId)->exists()) {
                throw ValidationException::withMessages(['addressId' => 'Vui lòng chọn địa chỉ nhận hàng trong sổ địa chỉ của bạn.']);
            }
            $preview = $this->calculate($this->selection($user, $itemIds), $coupons, strict: true, user: $user, points: $points);
            $couponIds = [];
            foreach ($preview['shops'] as $shop) {
                if ($shop['voucher'] !== null) {
                    $couponIds[$shop['shop']['id']] = $this->cartVouchers->quoteCode($shop['shop']['id'], $shop['voucher']['code'], $shop['subtotal'])['coupon']->id;
                }
            }
            $writer = app(\App\Services\Orders\Checkout::class);
            $quote = $writer->quote($user, ['addressId' => $addressId, 'itemIds' => $itemIds, 'couponIds' => $couponIds, 'points' => $points]);
            if ($expectedTotal !== null && VoucherMoney::cents($expectedTotal) !== VoucherMoney::cents($quote['total'])) {
                throw $this->totalChanged();
            }
            try {
                $result = $writer->place($user, $quote['quoteId'], 'checkout-'.Str::uuid());
            } catch (HttpExceptionInterface $exception) {
                if ($exception->getStatusCode() !== 409) {
                    throw $exception;
                }
                throw $this->totalChanged();
            }
            $order = DB::table('orders')->where('id', $result['orderId'])->firstOrFail();

            return ['orderId' => $order->id, 'orderCode' => $order->order_code, 'subtotal' => VoucherMoney::decimal(VoucherMoney::cents((string) $order->subtotal)),
                'discountAmount' => VoucherMoney::decimal(VoucherMoney::cents((string) $order->discount_amount)),
                'total' => VoucherMoney::decimal(VoucherMoney::cents((string) $order->total_amount)), 'paymentMethod' => self::PAYMENT_METHOD];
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
    private function calculate(array $groups, array $coupons, bool $strict, User $user, int $points = 0): array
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

        $benefits = app(PointRedemption::class)->allocate($user, array_column($shops, 'total'), $points);
        foreach ($shops as $index => &$shop) {
            $shop['total'] = $benefits[$index]['total'];
            $shop['pointsUsed'] = $benefits[$index]['pointsUsed'];
            $shop['pointsDiscount'] = $benefits[$index]['pointsDiscount'];
        }
        unset($shop);
        $pointsDiscount = array_sum(array_map(fn ($benefit) => VoucherMoney::cents($benefit['pointsDiscount']), $benefits));

        return [
            'pointsUsed' => $points, 'pointsDiscount' => VoucherMoney::decimal($pointsDiscount),
            'shops' => $shops,
            'itemCount' => $itemCount,
            'subtotal' => VoucherMoney::decimal($subtotal),
            'discountAmount' => VoucherMoney::decimal($discount),
            'total' => VoucherMoney::decimal($subtotal - $discount - $pointsDiscount),
        ];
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
}
