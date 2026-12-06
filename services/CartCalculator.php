<?php

declare(strict_types=1);

namespace app\services;

final class CartCalculator
{
    private const REGISTERED_DISCOUNT = 5;
    private const FREE_DELIVERY_THRESHOLD = 300_000;
    private const DELIVERY_COSTS = ['standard' => 40_000, 'express' => 70_000];

    /**
     * @param array<int, int> $quantities Quantities grouped by product ID.
     * @param array<int, array> $products Catalog products indexed by ID.
     * @param array<int, string> $sellers Seller names indexed by ID.
     */
    public function calculate(
        array $quantities,
        array $products,
        array $sellers,
        bool $isRegistered,
        string $deliveryMethod,
        ?string $promoCode,
        ?array $promo,
        string $date,
    ): array {
        $registrationDiscount = $isRegistered ? self::REGISTERED_DISCOUNT : 0;
        $beforePromo = 0;
        $discountedNumerators = [];
        $issues = [];
        $items = [];

        foreach ($quantities as $productId => $quantity) {
            $product = $products[$productId];
            $categoryDiscount = $product['categoryDiscountPercent'];
            $items[$productId] = [
                'productId' => $productId,
                'name' => $product['name'],
                'sellerId' => $product['sellerId'],
                'quantity' => $quantity,
                'available' => $categoryDiscount !== null,
                'unitPrice' => $product['price'],
                'subtotal' => $product['price'] * $quantity,
                'categoryDiscountPercent' => $categoryDiscount,
                'total' => null,
            ];

            if ($categoryDiscount === null) {
                $issues[] = [
                    'code' => 'product_unavailable',
                    'productId' => $productId,
                    'message' => 'Товар больше недоступен.',
                ];
                continue;
            }

            // Two percentage factors preserve the exact line price until the final rounding.
            $numerator = $items[$productId]['subtotal'] * (100 - $categoryDiscount) * (100 - $registrationDiscount);
            $discountedNumerators[$productId] = $numerator;
            $beforePromo += self::divideAndRound($numerator, 100);
        }

        $promoResult = $this->checkPromo($promoCode, $promo, $date, $beforePromo, $discountedNumerators !== []);
        $goodsBySeller = [];
        foreach ($discountedNumerators as $productId => $numerator) {
            $lineTotal = self::divideAndRound($numerator * (100 - $promoResult['discountPercent']), 10_000);
            $sellerId = $items[$productId]['sellerId'];
            $goodsBySeller[$sellerId] = ($goodsBySeller[$sellerId] ?? 0) + $lineTotal;
            $items[$productId]['total'] = $lineTotal / 100;
        }

        foreach ($goodsBySeller as $sellerId => $sellerTotal) {
            if ($sellerTotal === 0) {
                $issues[] = [
                    'code' => 'seller_total_zero',
                    'sellerId' => $sellerId,
                    'message' => 'Добавьте платный товар этого продавца или удалите его товары из корзины.',
                ];
            }
        }

        $canCheckout = $items !== [] && $issues === [];
        $goodsTotal = array_sum($goodsBySeller);
        $qualifiesForGift = $canCheckout && $goodsTotal >= self::FREE_DELIVERY_THRESHOLD;
        $freeDelivery = $qualifiesForGift && $deliveryMethod === 'standard';
        $deliveryCost = $canCheckout && !$freeDelivery ? self::DELIVERY_COSTS[$deliveryMethod] : 0;

        return [
            'items' => array_values($items),
            'registrationDiscountPercent' => $registrationDiscount,
            'promo' => $promoResult,
            'goodsTotal' => $goodsTotal / 100,
            'delivery' => [
                'method' => $deliveryMethod,
                'cost' => $canCheckout ? $deliveryCost / 100 : null,
                'free' => $freeDelivery,
            ],
            'gift' => $qualifiesForGift ? ['name' => 'Пробник протеина', 'quantity' => 1, 'total' => 0] : null,
            'canCheckout' => $canCheckout,
            'issues' => $issues,
            'total' => $canCheckout ? ($goodsTotal + $deliveryCost) / 100 : 0,
            'payments' => $this->payments($sellers, $goodsBySeller, $goodsTotal, $deliveryCost, $canCheckout),
        ];
    }

    private function checkPromo(?string $code, ?array $promo, string $date, int $beforePromo, bool $hasAvailableItems): array
    {
        $minimum = $promo['minimum_kopecks'] ?? null;
        $status = match (true) {
            $code === null => 'none',
            $promo === null => 'unknown',
            $date < $promo['starts_on'] => 'not_started',
            $date > $promo['ends_on'] => 'expired',
            !$hasAvailableItems => 'no_available_items',
            $minimum !== null && $beforePromo < (int) $minimum => 'minimum_not_met',
            default => 'applied',
        };

        return [
            'code' => $code,
            'status' => $status,
            'discountPercent' => $status === 'applied' ? (int) $promo['discount_percent'] : 0,
            'minimumAmount' => $minimum === null ? null : (int) $minimum / 100,
        ];
    }

    private function payments(array $sellers, array $goodsBySeller, int $goodsTotal, int $deliveryCost, bool $canCheckout): array
    {
        ksort($sellers, SORT_NUMERIC);
        $payments = [];
        $remainingDelivery = $deliveryCost;
        $remainingSellers = count($goodsBySeller);

        foreach ($sellers as $sellerId => $name) {
            $goods = $goodsBySeller[$sellerId] ?? 0;
            $share = 0;
            if ($deliveryCost > 0 && $goods > 0) {
                $remainingSellers--;
                $share = $remainingSellers === 0
                    ? $remainingDelivery
                    : min($remainingDelivery, self::divideAndRound($deliveryCost * $goods, $goodsTotal));
                $remainingDelivery -= $share;
            }
            $payments[] = [
                'sellerId' => $sellerId,
                'sellerName' => $name,
                'goodsTotal' => $goods / 100,
                'deliveryCost' => $share / 100,
                'total' => $canCheckout ? ($goods + $share) / 100 : 0,
            ];
        }

        return $payments;
    }

    private static function divideAndRound(int $numerator, int $denominator): int
    {
        return intdiv($numerator + intdiv($denominator, 2), $denominator);
    }
}
