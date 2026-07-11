<?php

declare(strict_types=1);

namespace MailQueue\Tests\Support;

use DateTimeImmutable;
use MailQueue\Contract\QueueStorageInterface;
use MailQueue\Message\DeliveryResult;
use MailQueue\Message\EmailMessage;
use MailQueue\Routing\TransportUsage;

class InMemoryQueueStorage implements QueueStorageInterface
{
    /**
     * @var list<EmailMessage>
     */
    private array $enqueued = [];

    public function enqueueMessage(EmailMessage $message): void
    {
        $this->enqueued[] = $message;
    }

    public function claimMessagesForDelivery(int $limit, DateTimeImmutable $staleBefore): array
    {
        return [];
    }

    public function requeueMessage(EmailMessage $message): void
    {
    }

    public function archiveProcessedMessage(EmailMessage $message, DeliveryResult $result): void
    {
    }

    public function collectTransportUsage(
        string $transportName,
        DateTimeImmutable $hourlySince,
        DateTimeImmutable $dailySince,
        DateTimeImmutable $monthlySince,
    ): TransportUsage {
        return new TransportUsage();
    }

    public function deleteArchivedMessagesOlderThan(DateTimeImmutable $before, int $limit): int
    {
        return 0;
    }

    public function clearArchivedSendLogsOlderThan(DateTimeImmutable $before, int $limit): int
    {
        return 0;
    }

    /**
     * @return list<EmailMessage>
     */
    public function enqueued(): array
    {
        return $this->enqueued;
    }
}
