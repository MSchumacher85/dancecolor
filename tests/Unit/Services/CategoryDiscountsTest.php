<?php

declare(strict_types=1);

namespace app\tests\Unit\Services;

use app\services\CategoryDiscounts;
use PHPUnit\Framework\TestCase;

final class CategoryDiscountsTest extends TestCase
{
    public function testDiscountComesFromTheStrongestActivePromotionOnFullyVisibleBranches(): void
    {
        $categories = [
            1 => ['parent_id' => null, 'is_visible' => true],
            2 => ['parent_id' => 1, 'is_visible' => false],
            3 => ['parent_id' => 2, 'is_visible' => true],
            4 => ['parent_id' => null, 'is_visible' => true],
            5 => ['parent_id' => 4, 'is_visible' => true],
        ];
        $promotions = [
            ['category_id' => 1, 'discount_percent' => 40, 'starts_on' => '2026-12-01', 'ends_on' => '2026-12-05'],
            ['category_id' => 3, 'discount_percent' => 50, 'starts_on' => '2026-12-01', 'ends_on' => '2026-12-05'],
            ['category_id' => 4, 'discount_percent' => 20, 'starts_on' => '2026-12-01', 'ends_on' => '2026-12-05'],
            ['category_id' => 5, 'discount_percent' => 10, 'starts_on' => '2026-12-01', 'ends_on' => '2026-12-05'],
            ['category_id' => 5, 'discount_percent' => 35, 'starts_on' => '2026-12-01', 'ends_on' => '2026-12-04'],
        ];
        $onLastDay = new CategoryDiscounts($categories, $promotions, '2026-12-05');
        $afterLastDay = new CategoryDiscounts($categories, $promotions, '2026-12-06');

        self::assertNull($onLastDay->forProduct([3]));
        self::assertSame(20, $onLastDay->forProduct([3, 5]));
        self::assertSame(40, $onLastDay->forProduct([1, 5]));
        self::assertSame(0, $afterLastDay->forProduct([3, 5]));
    }
}
