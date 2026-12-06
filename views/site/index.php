<?php

use yii\helpers\Html;
use yii\helpers\Url;

/** @var yii\web\View $this */
$this->title = 'Корзина';
$this->registerCssFile(Url::to('@web/build/cart.css'));
$this->registerJsFile(Url::to('@web/build/cart.js'), ['type' => 'module']);
?>
<?= Html::tag('div', '', [
    'id' => 'app',
    'data-catalog-url' => Url::to(['/api/cart/catalog']),
    'data-calculate-url' => Url::to(['/api/cart/calculate']),
]) ?>
