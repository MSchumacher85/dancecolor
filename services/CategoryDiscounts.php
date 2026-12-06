<?php

declare(strict_types=1);

namespace app\services;

final class CategoryDiscounts
{
    private array $activeDiscounts = [];

    public function __construct(private readonly array $categories, array $promotions, string $date)
    {
        foreach ($promotions as $promotion) {
            if ($date >= $promotion['starts_on'] && $date <= $promotion['ends_on']) {
                $id = $promotion['category_id'];
                $this->activeDiscounts[$id] = max($this->activeDiscounts[$id] ?? 0, (int) $promotion['discount_percent']);
            }
        }
    }

    public function forProduct(array $categoryIds): ?int
    {
        $discount = null;
        foreach ($categoryIds as $categoryId) {
            $branchDiscount = $this->forVisibleBranch((int) $categoryId);
            if ($branchDiscount !== null) {
                $discount = max($discount ?? 0, $branchDiscount);
            }
        }

        return $discount;
    }

    private function forVisibleBranch(int $categoryId): ?int
    {
        $discount = 0;
        $visited = [];

        while (true) {
            $category = $this->categories[$categoryId] ?? null;
            if ($category === null || !$category['is_visible'] || isset($visited[$categoryId])) {
                return null;
            }
            $visited[$categoryId] = true;
            $discount = max($discount, $this->activeDiscounts[$categoryId] ?? 0);

            if ($category['parent_id'] === null) {
                return $discount;
            }
            $categoryId = (int) $category['parent_id'];
        }
    }
}
