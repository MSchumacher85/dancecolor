<?php

use yii\helpers\Url;

/** @var yii\web\View $this */
$this->title = 'Корзина';
$this->registerJsFile(Url::to('@web/build/cart.js'), ['type' => 'module']);
?>
<div id="app"></div>
