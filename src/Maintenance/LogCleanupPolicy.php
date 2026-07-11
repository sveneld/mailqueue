<?php

declare(strict_types=1);

namespace MailQueue\Maintenance;

readonly class LogCleanupPolicy
{
    public function __construct(
        public int $clearSendLogsAfterDays = 30,
        public int $deleteArchivedMessagesAfterDays = 90,
        public int $batchSize = 500,
    ) {
    }
}
