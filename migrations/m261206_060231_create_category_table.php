<?php

use yii\db\Migration;

/**
 * Handles the creation of table `{{%category}}`.
 */
class m261206_060231_create_category_table extends Migration
{
    /**
     * {@inheritdoc}
     */
    public function safeUp()
    {
        $this->createTable('{{%category}}', [
            'id' => $this->primaryKey(),
            'name' => $this->string()->notNull(),
            'parent_id' => $this->integer(),
            'is_visible' => $this->boolean()->notNull()->defaultValue(true),
        ]);

        $this->addForeignKey('fk_category_parent', '{{%category}}', 'parent_id', '{{%category}}', 'id');
    }

    /**
     * {@inheritdoc}
     */
    public function safeDown()
    {
        $this->dropTable('{{%category}}');
    }
}
