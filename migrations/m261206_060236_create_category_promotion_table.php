<?php

use yii\db\Migration;

/**
 * Handles the creation of table `{{%category_promotion}}`.
 */
class m261206_060236_create_category_promotion_table extends Migration
{
    /**
     * {@inheritdoc}
     */
    public function safeUp()
    {
        $this->createTable('{{%category_promotion}}', [
            'id' => $this->primaryKey(),
            'category_id' => $this->integer()->notNull(),
            'discount_percent' => $this->smallInteger()->notNull(),
            'starts_on' => $this->date()->notNull(),
            'ends_on' => $this->date()->notNull(),
            'CHECK (discount_percent BETWEEN 1 AND 100)',
            'CHECK (starts_on <= ends_on)',
        ]);

        $this->addForeignKey('fk_category_promotion_category', '{{%category_promotion}}', 'category_id', '{{%category}}', 'id', 'CASCADE');
    }

    /**
     * {@inheritdoc}
     */
    public function safeDown()
    {
        $this->dropTable('{{%category_promotion}}');
    }
}
