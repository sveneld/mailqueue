<?php

declare(strict_types=1);

namespace MailQueue\Processing;

use MailQueue\Maintenance\LogCleanupReport;

readonly class QueueWorkerReport
{
    public function __construct(
        public ProcessingReport $processing,
        public LogCleanupReport $cleanup,
    ) {
    }
}
