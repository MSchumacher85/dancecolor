<?php

declare(strict_types=1);

namespace app\commands;

use Yii;
use yii\console\Controller;
use yii\console\Exception;
use yii\console\ExitCode;
use yii\db\Connection;
use yii\db\Query;

final class DemoController extends Controller
{
    /**
     * Заполняет каталог демонстрационными данными.
     */
    public function actionSeed(): int
    {
        $inserted = Yii::$app->db->transaction(fn(Connection $db): int => $this->seedCatalog($db));
        $this->stdout($inserted > 0
            ? "Демокаталог заполнен. Добавлено записей: {$inserted}.\n"
            : "Демокаталог уже заполнен.\n");

        return ExitCode::OK;
    }

    private function seedCatalog(Connection $db): int
    {
        $inserted = $this->seedRows($db, 'seller', ['id', 'name'], [
            [1, 'ООО «Спорт Питание»'],
            [2, 'ООО «Форма»'],
        ]);
        $inserted += $this->seedRows($db, 'category', ['id', 'name', 'parent_id', 'is_visible'], [
            [1, 'Спортивное питание', null, 1],
            [2, 'Протеин', 1, 1],
            [3, 'Мерч', null, 1],
            [5, 'Скрытая коллекция', 3, 0],
            [6, 'Распродажа', null, 1],
            [7, 'Бонусы', null, 1],
            [8, 'Для дома', 5, 1],
        ]);
        $inserted += $this->seedRows($db, 'product', ['id', 'name', 'price', 'seller_id'], [
            [1, 'Сывороточный протеин', 2400, 1],
            [2, 'Протеиновый батончик', 210, 1],
            [3, 'Футболка', 1000, 2],
            [4, 'Кружка', 1000, 2],
            [5, 'Шейкер', 600, 1],
            [6, 'Термокружка', 1200, 2],
        ]);
        $inserted += $this->seedRows($db, 'product_category', ['product_id', 'category_id'], [
            [1, 2], [2, 1], [3, 3], [4, 6], [4, 8], [5, 7], [6, 8],
        ], keyColumns: 2);
        $inserted += $this->seedRows($db, 'category_promotion', ['id', 'category_id', 'discount_percent', 'starts_on', 'ends_on'], [
            [1, 3, 20, '2025-01-01', '2035-12-31'],
            [2, 6, 10, '2025-01-01', '2035-12-31'],
            [3, 7, 100, '2025-01-01', '2035-12-31'],
            [4, 5, 50, '2025-01-01', '2035-12-31'],
            [5, 2, 25, '2024-01-01', '2024-12-31'],
        ]);
        $inserted += $this->seedRows($db, 'promo_code', ['id', 'code', 'discount_percent', 'starts_on', 'ends_on', 'minimum_amount'], [
            [1, 'SPORT10', 10, '2025-01-01', '2035-12-31', null],
            [2, 'START15', 15, '2025-01-01', '2035-12-31', '2000.00'],
            [3, 'OLD10', 10, '2024-01-01', '2024-12-31', null],
            [4, 'FUTURE10', 10, '2036-01-01', '2040-12-31', null],
        ]);

        return $inserted;
    }

    private function seedRows(Connection $db, string $table, array $columns, array $rows, int $keyColumns = 1): int
    {
        $inserted = 0;
        $tableName = '{{%' . $table . '}}';
        foreach ($rows as $values) {
            $record = array_combine($columns, $values);
            $key = array_slice($record, 0, $keyColumns, true);
            $existing = (new Query())->select($columns)->from($tableName)->where($key)->one($db);
            if ($existing === false) {
                $inserted += $db->createCommand()->insert($tableName, $record)->execute();
                continue;
            }

            foreach ($record as $column => $value) {
                // PDO may return numeric columns as strings.
                $stored = $existing[$column];
                if (($stored === null) !== ($value === null) || (string) $stored !== (string) $value) {
                    $keyDescription = http_build_query($key, '', ', ');
                    throw new Exception("Демокаталог конфликтует с записью в таблице {$table} ({$keyDescription}).");
                }
            }
        }

        return $inserted;
    }
}
