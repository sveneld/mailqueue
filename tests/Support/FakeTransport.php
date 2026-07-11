<?php

declare(strict_types=1);

namespace MailQueue\Tests\Support;

use MailQueue\Contract\MailTransportInterface;
use MailQueue\Message\DeliveryResult;
use MailQueue\Message\EmailMessage;

class FakeTransport implements MailTransportInterface
{
    /**
     * @param list<string> $log
     */
    public function __construct(
        private readonly string $name,
        private readonly bool $successful,
        private readonly array $log = [],
    ) {
    }

    public function name(): string
    {
        return $this->name;
    }

    public function send(EmailMessage $message): DeliveryResult
    {
        return $this->successful
            ? DeliveryResult::success($this->name, $this->log ?: ['sent to ' . $message->recipient->email])
            : DeliveryResult::failure($this->name, $this->log ?: ['failed for ' . $message->recipient->email]);
    }
}
