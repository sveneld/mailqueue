<?php

declare(strict_types=1);

namespace MailQueue\Maintenance;

readonly class LogCleanupReport
{
    public function __construct(
        public int $clearedSendLogs = 0,
        public int $deletedArchivedMessages = 0,
    ) {
    }
}
