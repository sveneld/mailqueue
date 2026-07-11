<?php

declare(strict_types=1);

namespace MailQueue\Processing;

use MailQueue\Maintenance\MailLogCleanup;

class QueueWorker
{
    public function __construct(
        private readonly QueueProcessor $processor,
        private readonly MailLogCleanup $cleanup,
    ) {
    }

    public function run(int $limit = 5): QueueWorkerReport
    {
        return new QueueWorkerReport(
            processing: $this->processor->process($limit),
            cleanup: $this->cleanup->cleanup(),
        );
    }
}
