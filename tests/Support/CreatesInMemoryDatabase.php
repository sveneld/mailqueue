<?php

declare(strict_types=1);

namespace MailQueue\Tests\Support;

use MailQueue\Database\PdoDatabaseAdapter;
use MailQueue\Queue\DatabaseQueueStorage;
use PDO;
use PDOStatement;

trait CreatesInMemoryDatabase
{
    protected function queryOrFail(PDO $pdo, string $sql): PDOStatement
    {
        $statement = $pdo->query($sql);
        if ($statement === false) {
            throw new \RuntimeException(sprintf('Query failed: %s', $sql));
        }

        return $statement;
    }

    /**
     * @param-out PDO $pdo
     */
    protected function createStorage(?PDO &$pdo = null): DatabaseQueueStorage
    {
        $pdo = new PDO('sqlite::memory:');
        $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $pdo->exec(
            'CREATE TABLE mail (
                autoincrement_id INTEGER PRIMARY KEY AUTOINCREMENT,
                recipient_email TEXT NOT NULL,
                recipient_name TEXT NOT NULL,
                type TEXT NOT NULL,
                subject TEXT NOT NULL,
                body TEXT NOT NULL,
                attachments TEXT NOT NULL,
                priority TEXT NOT NULL,
                add_date TEXT NOT NULL,
                claimed_at TEXT NULL,
                status TEXT NOT NULL
            )'
        );
        $pdo->exec(
            'CREATE TABLE mail_log (
                autoincrement_id INTEGER PRIMARY KEY AUTOINCREMENT,
                recipient_email TEXT NOT NULL,
                recipient_name TEXT NOT NULL,
                type TEXT NOT NULL,
                subject TEXT NOT NULL,
                body TEXT NOT NULL,
                attachments TEXT NOT NULL,
                priority TEXT NOT NULL,
                add_date TEXT NOT NULL,
                send_date TEXT NOT NULL,
                send_log TEXT NOT NULL,
                send_type TEXT NOT NULL
            )'
        );

        return new DatabaseQueueStorage(new PdoDatabaseAdapter($pdo), allowUnsafeSingleConsumer: true);
    }
}
