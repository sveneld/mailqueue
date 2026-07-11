<?php

declare(strict_types=1);

namespace MailQueue\Contract;

use DateTimeImmutable;
use MailQueue\Message\DeliveryResult;
use MailQueue\Message\EmailMessage;
use MailQueue\Routing\TransportUsage;

interface QueueStorageInterface
{
    public function enqueueMessage(EmailMessage $message): void;

    /**
     * @return list<EmailMessage>
     */
    public function claimMessagesForDelivery(int $limit, DateTimeImmutable $staleBefore): array;

    public function requeueMessage(EmailMessage $message): void;

    public function archiveProcessedMessage(EmailMessage $message, DeliveryResult $result): void;

    public function collectTransportUsage(
        string $transportName,
        DateTimeImmutable $hourlySince,
        DateTimeImmutable $dailySince,
        DateTimeImmutable $monthlySince,
    ): TransportUsage;

    public function deleteArchivedMessagesOlderThan(DateTimeImmutable $before, int $limit): int;

    public function clearArchivedSendLogsOlderThan(DateTimeImmutable $before, int $limit): int;
}
