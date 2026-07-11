<?php

declare(strict_types=1);

namespace MailQueue\Queue;

readonly class QueueTableNames
{
    public function __construct(
        public string $queueTable = 'mail',
        public string $logTable = 'mail_log',
    ) {
        foreach ([$this->queueTable, $this->logTable] as $table) {
            if (!preg_match('/^[A-Za-z0-9_]+$/', $table)) {
                throw new \InvalidArgumentException(sprintf('Unsafe table name: %s', $table));
            }
        }
    }
}
