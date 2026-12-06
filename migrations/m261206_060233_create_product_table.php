<?php

use yii\db\Migration;

/**
 * Handles the creation of table `{{%product}}`.
 */
class m261206_060233_create_product_table extends Migration
{
    /**
     * {@inheritdoc}
     */
    public function safeUp()
    {
        $this->createTable('{{%product}}', [
            'id' => $this->primaryKey(),
            'name' => $this->string()->notNull(),
            'price' => $this->integer()->unsigned()->notNull(),
            'seller_id' => $this->integer()->notNull(),
        ]);

        $this->addForeignKey('fk_product_seller', '{{%product}}', 'seller_id', '{{%seller}}', 'id');
    }

    /**
     * {@inheritdoc}
     */
    public function safeDown()
    {
        $this->dropTable('{{%product}}');
    }
}
