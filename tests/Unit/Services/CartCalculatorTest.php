<?php

declare(strict_types=1);

namespace app\tests\Unit\Services;

use app\services\CartCalculator;
use PHPUnit\Framework\TestCase;

final class CartCalculatorTest extends TestCase
{
    private const SELLERS = [2 => 'Форма', 1 => 'Спорт Питание'];

    public function testDiscountsAreAppliedInSequenceAndLineTotalRoundsHalfUp(): void
    {
        $result = (new CartCalculator())->calculate(
            [1 => 3],
            [1 => $this->product(199)],
            self::SELLERS,
            true,
            'standard',
            'SAVE10',
            $this->promo(),
            '2026-12-05',
        );

        self::assertSame(597, $result['items'][0]['subtotal']);
        self::assertSame(510.44, $result['items'][0]['total']);
        self::assertSame(910.44, $result['payments'][0]['total']);
        self::assertSame(0, $result['payments'][1]['total']);
    }

    public function testPromoMinimumUsesRoundedLinesButActualDiscountUsesExactBase(): void
    {
        $calculator = new CartCalculator();
        $products = [1 => $this->product(1, categoryDiscount: 7)];
        $atMinimum = $calculator->calculate(
            [1 => 1], $products, self::SELLERS, true, 'standard', 'SAVE10', $this->promo(88), '2026-12-05',
        );
        $belowMinimum = $calculator->calculate(
            [1 => 1], $products, self::SELLERS, true, 'standard', 'SAVE10', $this->promo(89), '2026-12-05',
        );

        self::assertSame('applied', $atMinimum['promo']['status']);
        self::assertSame(0.8, $atMinimum['goodsTotal']);
        self::assertSame('minimum_not_met', $belowMinimum['promo']['status']);
        self::assertSame(0.88, $belowMinimum['goodsTotal']);
        self::assertSame(400, $belowMinimum['delivery']['cost']);
    }

    public function testPromoCanRemoveFreeDeliveryButExpressStillQualifiesForGiftAtThreshold(): void
    {
        $calculator = new CartCalculator();
        $products = [1 => $this->product(3100), 2 => $this->product(3000)];
        $free = $calculator->calculate([1 => 1], $products, self::SELLERS, false, 'standard', null, null, '2026-12-05');
        $discounted = $calculator->calculate(
            [1 => 1], $products, self::SELLERS, false, 'standard', 'SAVE10', $this->promo(), '2026-12-05',
        );
        $express = $calculator->calculate([2 => 1], $products, self::SELLERS, false, 'express', null, null, '2026-12-05');

        self::assertTrue($free['delivery']['free']);
        self::assertNotNull($free['gift']);
        self::assertNull($discounted['gift']);
        self::assertSame(3190, $discounted['total']);
        self::assertSame(700, $express['delivery']['cost']);
        self::assertNotNull($express['gift']);
    }

    public function testZeroTotalOfOneSellerBlocksDeliveryEvenWithPaidItemsFromAnotherSeller(): void
    {
        $products = [1 => $this->product(500, categoryDiscount: 100), 2 => $this->product(3500, sellerId: 2), 3 => $this->product(100)];
        $calculator = new CartCalculator();
        $blocked = $calculator->calculate(
            [1 => 1, 2 => 1], $products, self::SELLERS, false, 'standard', null, null, '2026-12-05',
        );
        $allowed = $calculator->calculate(
            [1 => 1, 2 => 1, 3 => 1], $products, self::SELLERS, false, 'standard', null, null, '2026-12-05',
        );

        self::assertFalse($blocked['canCheckout']);
        self::assertSame('seller_total_zero', $blocked['issues'][0]['code']);
        self::assertSame(1, $blocked['issues'][0]['sellerId']);
        self::assertSame(3500, $blocked['goodsTotal']);
        self::assertSame(0, array_sum(array_column($blocked['payments'], 'total')));
        self::assertNull($blocked['gift']);
        self::assertNull($blocked['delivery']['cost']);
        self::assertTrue($allowed['canCheckout']);
        self::assertSame(3600, $allowed['total']);
    }

    public function testSmallerSellerIdReceivesTheRoundedDeliveryShare(): void
    {
        $result = (new CartCalculator())->calculate(
            [2 => 1, 1 => 1],
            [1 => $this->product(1), 2 => $this->product(639, sellerId: 2)],
            self::SELLERS,
            false,
            'standard',
            null,
            null,
            '2026-12-05',
        );

        self::assertSame([1, 2], array_column($result['payments'], 'sellerId'));
        self::assertSame([0.63, 399.37], array_column($result['payments'], 'deliveryCost'));
        self::assertSame($result['total'], (int) array_sum(array_column($result['payments'], 'total')));
    }

    public function testUnavailableProductStaysVisibleInTheResultAndBlocksCheckout(): void
    {
        $result = (new CartCalculator())->calculate(
            [1 => 1, 2 => 1],
            [1 => $this->product(1000, categoryDiscount: null), 2 => $this->product(500)],
            self::SELLERS,
            false,
            'standard',
            null,
            null,
            '2026-12-05',
        );

        self::assertSame('product_unavailable', $result['issues'][0]['code']);
        self::assertNull($result['items'][0]['total']);
        self::assertSame(500, $result['goodsTotal']);
        self::assertFalse($result['canCheckout']);
        self::assertSame(0, $result['total']);
    }

    public function testPromoStartsAndEndsOnTheSpecifiedDays(): void
    {
        $calculator = new CartCalculator();
        $products = [1 => $this->product(100)];
        foreach ([
            '2026-11-30' => 'not_started',
            '2026-12-01' => 'applied',
            '2026-12-05' => 'applied',
            '2026-12-06' => 'expired',
        ] as $date => $status) {
            $result = $calculator->calculate([1 => 1], $products, self::SELLERS, false, 'standard', 'SAVE10', $this->promo(), $date);
            self::assertSame($status, $result['promo']['status']);
        }
    }

    private function product(int $price, int $sellerId = 1, ?int $categoryDiscount = 0): array
    {
        return [
            'name' => 'Товар',
            'price' => $price,
            'sellerId' => $sellerId,
            'categoryDiscountPercent' => $categoryDiscount,
        ];
    }

    private function promo(?int $minimum = null): array
    {
        return [
            'minimum_kopecks' => $minimum,
            'discount_percent' => 10,
            'starts_on' => '2026-12-01',
            'ends_on' => '2026-12-05',
        ];
    }
}
