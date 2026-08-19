<?php

declare(strict_types=1);

namespace MailQueue\Tests\Queue;

use MailQueue\Message\DeliveryResult;
use MailQueue\Message\EmailMessage;
use MailQueue\Message\Recipient;
use MailQueue\Support\Scalars;
use MailQueue\Tests\Support\CreatesInMemoryDatabase;
use PHPUnit\Framework\Attributes\TestDox;
use PHPUnit\Framework\TestCase;
use PDO;

class DatabaseQueueStorageTest extends TestCase
{
    use CreatesInMemoryDatabase;

    #[TestDox('Queue storage can enqueue claim and archive a message')]
    public function testEnqueueClaimAndArchiveRoundTrip(): void
    {
        $storage = $this->createStorage($pdo);
        $message = new EmailMessage(
            new Recipient('user@example.com', 'User'),
            'Subject',
            '<strong>Body</strong>',
            'registration',
            3
        );

        $storage->enqueueMessage($message);
        $messages = $storage->claimMessagesForDelivery(5, new \DateTimeImmutable('-10 minutes'));

        self::assertCount(1, $messages);
        self::assertNotNull($messages[0]->queueId);
        self::assertNotNull($messages[0]->claimedAt);

        $storage->archiveProcessedMessage(
            $messages[0],
            DeliveryResult::success('smtp', ['accepted'])
        );

        self::assertSame(0, (int) $this->queryOrFail($pdo, 'SELECT COUNT(*) FROM mail')->fetchColumn());
        self::assertSame(1, (int) $this->queryOrFail($pdo, 'SELECT COUNT(*) FROM mail_log')->fetchColumn());
        self::assertSame('smtp', (string) $this->queryOrFail($pdo, 'SELECT send_type FROM mail_log LIMIT 1')->fetchColumn());
    }

    #[TestDox('Queue storage requeues a claimed message without changing the original add date')]
    public function testRequeueKeepsOriginalAddDateAndClearsClaim(): void
    {
        $storage = $this->createStorage($pdo);
        $pdo->exec(
            "INSERT INTO mail (recipient_email, recipient_name, type, subject, body, attachments, priority, add_date, claimed_at, status)
             VALUES ('user@example.com', 'User', 'registration', 'Subject', '<p>Body</p>', '[]', '3', '2026-07-11 10:00:00', null, 'new')"
        );

        $messages = $storage->claimMessagesForDelivery(5, new \DateTimeImmutable('-10 minutes'));
        self::assertCount(1, $messages);

        $storage->requeueMessage($messages[0]);

        $row = Scalars::stringKeyedArray($this->queryOrFail($pdo, 'SELECT status, add_date, claimed_at, attachments FROM mail LIMIT 1')->fetch(PDO::FETCH_ASSOC));

        self::assertSame('new', $row['status']);
        self::assertSame('2026-07-11 10:00:00', $row['add_date']);
        self::assertNull($row['claimed_at']);
        $attachments = Scalars::array(json_decode(Scalars::string($row['attachments'] ?? null), true, 512, JSON_THROW_ON_ERROR));
        self::assertSame([], $attachments['meta'] ?? []);
    }

    #[TestDox('Queue storage collects hourly daily and monthly usage in one query result')]
    public function testCollectTransportUsageReturnsAggregatedCounters(): void
    {
        $storage = $this->createStorage($pdo);
        $pdo->exec(
            "INSERT INTO mail_log (recipient_email, recipient_name, type, subject, body, attachments, priority, add_date, send_date, send_log, send_type) VALUES
            ('user1@example.com', 'User 1', 'registration', 'Subject', '<p>Body</p>', '[]', '3', '2026-07-11 09:00:00', datetime('now', '-30 minutes'), '[]', 'sendpulse'),
            ('user2@example.com', 'User 2', 'registration', 'Subject', '<p>Body</p>', '[]', '3', '2026-07-11 08:00:00', datetime('now', '-2 hours'), '[]', 'sendpulse'),
            ('user3@example.com', 'User 3', 'registration', 'Subject', '<p>Body</p>', '[]', '3', '2026-07-11 07:00:00', datetime('now', '-20 days'), '[]', 'sendpulse')"
        );

        $usage = $storage->collectTransportUsage(
            'sendpulse',
            new \DateTimeImmutable('-1 hour'),
            new \DateTimeImmutable('-1 day'),
            new \DateTimeImmutable('-30 days')
        );

        self::assertSame(1, $usage->hourly);
        self::assertSame(2, $usage->daily);
        self::assertSame(3, $usage->monthly);
    }
}
