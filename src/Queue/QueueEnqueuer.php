<?php

declare(strict_types=1);

namespace MailQueue\Queue;

use MailQueue\Contract\QueueStorageInterface;
use MailQueue\Message\EmailMessage;

class QueueEnqueuer
{
    public function __construct(private readonly QueueStorageInterface $storage)
    {
    }

    public function enqueue(EmailMessage $message): void
    {
        $this->storage->enqueueMessage($message);
    }
}
