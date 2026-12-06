<?php

declare(strict_types=1);

namespace app\services;

use yii\db\Connection;
use yii\db\Expression;
use yii\db\Query;

final class CatalogRepository
{
    public function __construct(private readonly Connection $db)
    {
    }

    public function products(string $date, ?array $productIds = null): array
    {
        $query = (new Query())->from('{{%product}}')->orderBy('id')->indexBy('id');
        if ($productIds !== null) {
            $query->where(['id' => $productIds]);
        }
        $products = $query->all($this->db);
        if ($products === []) {
            return [];
        }

        $categories = (new Query())->from('{{%category}}')->indexBy('id')->all($this->db);
        $promotions = (new Query())->from('{{%category_promotion}}')->all($this->db);
        $discounts = new CategoryDiscounts($categories, $promotions, $date);

        $assignments = (new Query())->from('{{%product_category}}')
            ->where(['product_id' => array_keys($products)])
            ->all($this->db);
        $categoriesByProduct = [];
        foreach ($assignments as $assignment) {
            $categoriesByProduct[$assignment['product_id']][] = $assignment['category_id'];
        }

        foreach ($products as $id => $product) {
            $products[$id] = [
                'id' => (int) $id,
                'name' => $product['name'],
                'price' => (int) $product['price'],
                'sellerId' => (int) $product['seller_id'],
                'categoryDiscountPercent' => $discounts->forProduct($categoriesByProduct[$id] ?? []),
            ];
        }

        return $products;
    }

    public function sellers(): array
    {
        return (new Query())->select('name')->from('{{%seller}}')->orderBy('id')->indexBy('id')->column($this->db);
    }

    public function promoCode(string $code): ?array
    {
        $promo = (new Query())->select([
            'code', 'discount_percent', 'starts_on', 'ends_on',
            'minimum_kopecks' => new Expression('CAST([[minimum_amount]] * 100 AS UNSIGNED)'),
        ])->from('{{%promo_code}}')->where(['code' => $code])->one($this->db);

        return $promo !== false && strtoupper($promo['code']) === $code ? $promo : null;
    }
}
