<?php

declare(strict_types=1);

namespace MailQueue\Adapters\Yii\Migrations;

use yii\db\Migration;

class M240711000000CreateMailQueueTables extends Migration
{
    public string $queueTable = '{{%mail}}';
    public string $logTable = '{{%mail_log}}';

    public function safeUp(): void
    {
        $this->createTable($this->queueTable, [
            'autoincrement_id' => $this->bigPrimaryKey(),
            'recipient_email' => $this->string(255)->notNull(),
            'recipient_name' => $this->string(255)->notNull()->defaultValue(''),
            'type' => $this->string(100)->notNull()->defaultValue('other'),
            'subject' => $this->string(255)->notNull(),
            'body' => $this->text()->notNull(),
            'attachments' => $this->text()->notNull(),
            'priority' => $this->integer()->notNull()->defaultValue(3),
            'status' => $this->string(20)->notNull()->defaultValue('new'),
            'add_date' => $this->dateTime()->notNull(),
            'claimed_at' => $this->dateTime()->null(),
        ]);
        $this->createIndex('idx-mail-status-priority-add-date', $this->queueTable, ['status', 'priority', 'add_date']);
        $this->createIndex('idx-mail-claimed-at', $this->queueTable, 'claimed_at');

        $this->createTable($this->logTable, [
            'autoincrement_id' => $this->bigPrimaryKey(),
            'recipient_email' => $this->string(255)->notNull(),
            'recipient_name' => $this->string(255)->notNull()->defaultValue(''),
            'type' => $this->string(100)->notNull()->defaultValue('other'),
            'subject' => $this->string(255)->notNull(),
            'body' => $this->text()->notNull(),
            'attachments' => $this->text()->notNull(),
            'priority' => $this->integer()->notNull()->defaultValue(3),
            'add_date' => $this->dateTime()->notNull(),
            'send_date' => $this->dateTime()->notNull(),
            'send_log' => $this->text()->notNull(),
            'send_type' => $this->string(100)->notNull(),
        ]);
        $this->createIndex('idx-mail-log-send-type-send-date', $this->logTable, ['send_type', 'send_date']);
        $this->createIndex('idx-mail-log-send-date', $this->logTable, 'send_date');
    }

    public function safeDown(): void
    {
        $this->dropTable($this->logTable);
        $this->dropTable($this->queueTable);
    }
}
