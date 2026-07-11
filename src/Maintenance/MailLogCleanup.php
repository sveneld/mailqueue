<?php

declare(strict_types=1);

namespace MailQueue\Maintenance;

use MailQueue\Contract\QueueStorageInterface;

class MailLogCleanup
{
    public function __construct(
        private readonly QueueStorageInterface $storage,
        private readonly LogCleanupPolicy $policy = new LogCleanupPolicy(),
    ) {
    }

    public function cleanup(): LogCleanupReport
    {
        $now = new \DateTimeImmutable();

        return new LogCleanupReport(
            clearedSendLogs: $this->storage->clearArchivedSendLogsOlderThan(
                $now->modify(sprintf('-%d days', $this->policy->clearSendLogsAfterDays)),
                $this->policy->batchSize
            ),
            deletedArchivedMessages: $this->storage->deleteArchivedMessagesOlderThan(
                $now->modify(sprintf('-%d days', $this->policy->deleteArchivedMessagesAfterDays)),
                $this->policy->batchSize
            ),
        );
    }
}
