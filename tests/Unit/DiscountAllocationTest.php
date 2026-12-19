<?php

namespace Tests\Unit;

use App\Services\Checkout\Checkout;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Chia tiền giảm của đơn con xuống từng dòng: tổng luôn khớp đến từng xu.
 */
class DiscountAllocationTest extends TestCase
{
    /** @return array<string, array{0: int, 1: list<int>, 2: list<int>}> */
    public static function cases(): array
    {
        return [
            'chia đều' => [300, [1000, 1000, 1000], [100, 100, 100]],
            'theo tỷ lệ' => [2500005, [20000000, 5000050], [2000000, 500005]],
            'phần dư 1 xu cho dòng đầu khi bằng nhau' => [100, [100, 100, 100], [34, 33, 33]],
            'phần dư cho phần lẻ lớn nhất' => [10, [10, 20, 40], [1, 3, 6]],
            'không giảm' => [0, [500, 700], [0, 0]],
            'giảm bằng tiền hàng' => [1200, [500, 700], [500, 700]],
            // Tích tiền giảm × thành tiền vượt giới hạn số nguyên 64 bit (trước đây làm checkout lỗi 500).
            'dòng 60 triệu giảm 50%' => [3_000_000_000, [6_000_000_000], [3_000_000_000]],
            'số lớn nhiều dòng' => [4_500_000_001, [6_000_000_000, 3_000_000_000, 1], [3_000_000_000, 1_500_000_000, 1]],
            'số lớn chia tỷ lệ' => [333_333_333_333, [700_000_000_000, 300_000_000_000], [233_333_333_333, 100_000_000_000]],
            'gần giới hạn tiền' => [99_999_999_999_999, [99_999_999_999_999, 1], [99_999_999_999_998, 1]],
        ];
    }

    /**
     * @param  list<int>  $totals
     * @param  list<int>  $expected
     */
    #[DataProvider('cases')]
    public function test_shares_add_up_to_the_discount(int $discount, array $totals, array $expected): void
    {
        $shares = Checkout::allocate($discount, $totals);

        $this->assertSame($expected, $shares);
        $this->assertSame($discount, array_sum($shares));
        foreach ($shares as $index => $share) {
            $this->assertLessThanOrEqual($totals[$index], $share);
        }
    }
}
