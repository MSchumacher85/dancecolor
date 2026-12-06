<?php

declare(strict_types=1);

namespace app\controllers\api;

use app\services\CartCalculator;
use app\services\CatalogRepository;
use DateTimeImmutable;
use DateTimeZone;
use JsonException;
use stdClass;
use Yii;
use yii\db\Connection;
use yii\filters\VerbFilter;
use yii\web\BadRequestHttpException;
use yii\web\Controller;
use yii\web\Response;
use yii\web\UnprocessableEntityHttpException;
use yii\web\UnsupportedMediaTypeHttpException;

final class CartController extends Controller
{
    private const MAX_ITEMS = 100;

    // Both actions only read the catalog. Registration and cart state are supplied by the caller.
    public $enableCsrfValidation = false;

    public function behaviors(): array
    {
        return [
            'verbs' => [
                'class' => VerbFilter::class,
                'actions' => ['catalog' => ['GET'], 'calculate' => ['POST']],
            ],
        ];
    }

    public function beforeAction($action): bool
    {
        $this->response->format = Response::FORMAT_JSON;
        $this->response->headers->set('Cache-Control', 'no-store');

        return parent::beforeAction($action);
    }

    public function actionCatalog(): array
    {
        $date = $this->shopDate();
        return Yii::$app->db->transaction(static function (Connection $db) use ($date): array {
            $catalog = new CatalogRepository($db);
            $products = array_filter(
                $catalog->products($date),
                static fn(array $product): bool => $product['categoryDiscountPercent'] !== null,
            );
            $sellers = $catalog->sellers();
            return ['products' => array_values(array_map(static function (array $product) use ($sellers): array {
                $product['sellerName'] = $sellers[$product['sellerId']];
                return $product;
            }, $products))];
        });
    }

    public function actionCalculate(): array
    {
        $date = $this->shopDate();
        $data = $this->readJson();
        $quantities = $this->readQuantities($data->items ?? null);
        $isRegistered = property_exists($data, 'isRegistered') ? $data->isRegistered : false;
        if (!is_bool($isRegistered)) {
            throw new UnprocessableEntityHttpException('Поле isRegistered должно быть логическим значением.');
        }

        $delivery = property_exists($data, 'delivery') ? $data->delivery : 'standard';
        if (!in_array($delivery, ['standard', 'express'], true)) {
            throw new UnprocessableEntityHttpException('Поле delivery должно быть standard или express.');
        }

        $code = $data->promoCode ?? '';
        if (!is_string($code) || mb_strlen(trim($code)) > 64) {
            throw new UnprocessableEntityHttpException('Поле promoCode должно быть строкой до 64 символов.');
        }
        $code = strtoupper(trim($code));
        $code = $code === '' ? null : $code;

        return Yii::$app->db->transaction(static function (Connection $db) use ($date, $quantities, $isRegistered, $delivery, $code): array {
            $catalog = new CatalogRepository($db);
            $products = $catalog->products($date, array_keys($quantities));
            $unknown = array_diff_key($quantities, $products);
            if ($unknown !== []) {
                throw new UnprocessableEntityHttpException('Неизвестные ID товаров: ' . implode(', ', array_keys($unknown)) . '.');
            }

            return (new CartCalculator())->calculate(
                $quantities,
                $products,
                $catalog->sellers(),
                $isRegistered,
                $delivery,
                $code,
                $code === null ? null : $catalog->promoCode($code),
                $date,
            );
        });
    }

    private function readJson(): stdClass
    {
        $contentType = explode(';', (string) $this->request->contentType, 2)[0];
        if (strtolower(trim($contentType)) !== 'application/json') {
            throw new UnsupportedMediaTypeHttpException('Отправьте корзину с Content-Type: application/json.');
        }

        try {
            $body = json_decode($this->request->rawBody, flags: JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            throw new BadRequestHttpException('Некорректный JSON.');
        }
        if (!$body instanceof stdClass) {
            throw new BadRequestHttpException('Тело запроса должно быть JSON-объектом.');
        }

        return $body;
    }

    private function readQuantities(mixed $items): array
    {
        if (!is_array($items)) {
            throw new UnprocessableEntityHttpException('Поле items должно быть массивом позиций.');
        }

        $quantities = [];
        $units = 0;
        foreach ($items as $index => $item) {
            $productId = $item->productId ?? null;
            $quantity = $item->quantity ?? null;
            if (!is_int($productId) || $productId <= 0 || !is_int($quantity) || $quantity <= 0) {
                throw new UnprocessableEntityHttpException("Для позиции items[$index] нужны положительные целые productId и quantity.");
            }

            // The total cap keeps prices and delivery allocation within integer and JSON precision.
            if ($quantity > self::MAX_ITEMS - $units) {
                throw new UnprocessableEntityHttpException('В корзине допускается до ' . self::MAX_ITEMS . ' единиц товара.');
            }
            $units += $quantity;
            $quantities[$productId] = ($quantities[$productId] ?? 0) + $quantity;
        }

        return $quantities;
    }

    private function shopDate(): string
    {
        return (new DateTimeImmutable('now', new DateTimeZone('Europe/Moscow')))->format('Y-m-d');
    }
}
