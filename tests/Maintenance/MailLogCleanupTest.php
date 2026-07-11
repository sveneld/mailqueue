<?php

declare(strict_types=1);

namespace MailQueue\Tests\Maintenance;

use MailQueue\Maintenance\LogCleanupPolicy;
use MailQueue\Maintenance\MailLogCleanup;
use MailQueue\Tests\Support\CreatesInMemoryDatabase;
use PHPUnit\Framework\Attributes\TestDox;
use PHPUnit\Framework\TestCase;

class MailLogCleanupTest extends TestCase
{
    use CreatesInMemoryDatabase;

    #[TestDox('Mail log cleanup clears old send logs and deletes very old archived messages')]
    public function testCleanupClearsAndDeletesArchivedLogs(): void
    {
        $storage = $this->createStorage($pdo);
        $pdo->exec(
            "INSERT INTO mail_log (recipient_email, recipient_name, type, subject, body, attachments, priority, add_date, send_date, send_log, send_type) VALUES
            ('old@example.com', 'Old', 'registration', 'Subject', '<p>Body</p>', '[]', '3', '2026-07-11 09:00:00', datetime('now', '-120 days'), '[\"old\"]', 'sendpulse'),
            ('mid@example.com', 'Mid', 'registration', 'Subject', '<p>Body</p>', '[]', '3', '2026-07-11 09:00:00', datetime('now', '-40 days'), '[\"mid\"]', 'sendpulse'),
            ('fresh@example.com', 'Fresh', 'registration', 'Subject', '<p>Body</p>', '[]', '3', '2026-07-11 09:00:00', datetime('now', '-5 days'), '[\"fresh\"]', 'sendpulse')"
        );

        $cleanup = new MailLogCleanup($storage, new LogCleanupPolicy(
            clearSendLogsAfterDays: 30,
            deleteArchivedMessagesAfterDays: 90,
            batchSize: 10,
        ));

        $report = $cleanup->cleanup();

        self::assertSame(2, $report->clearedSendLogs);
        self::assertSame(1, $report->deletedArchivedMessages);
        self::assertSame(2, (int) $this->queryOrFail($pdo, 'SELECT COUNT(*) FROM mail_log')->fetchColumn());
        self::assertSame(1, (int) $this->queryOrFail($pdo, "SELECT COUNT(*) FROM mail_log WHERE send_log = ''")->fetchColumn());
    }
}
