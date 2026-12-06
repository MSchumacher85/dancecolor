<?php

use yii\db\Migration;

/**
 * Handles the creation of table `{{%promo_code}}`.
 */
class m261206_060238_create_promo_code_table extends Migration
{
    /**
     * {@inheritdoc}
     */
    public function safeUp()
    {
        $this->createTable('{{%promo_code}}', [
            'id' => $this->primaryKey(),
            'code' => $this->string(64)->notNull()->unique(),
            'discount_percent' => $this->smallInteger()->notNull(),
            'starts_on' => $this->date()->notNull(),
            'ends_on' => $this->date()->notNull(),
            'minimum_amount' => $this->decimal(12, 2),
            'CHECK (discount_percent BETWEEN 1 AND 100)',
            'CHECK (starts_on <= ends_on)',
            'CHECK (minimum_amount >= 0)',
        ]);
    }

    /**
     * {@inheritdoc}
     */
    public function safeDown()
    {
        $this->dropTable('{{%promo_code}}');
    }
}
