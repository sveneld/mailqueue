<?php

declare(strict_types=1);

namespace MailQueue\Transport;

use MailQueue\Contract\MailTransportInterface;
use MailQueue\Message\DeliveryResult;
use MailQueue\Message\EmailMessage;

class DeferredTransport implements MailTransportInterface
{
    public function __construct(private readonly string $name = 'deferred')
    {
    }

    public function name(): string
    {
        return $this->name;
    }

    public function send(EmailMessage $message): DeliveryResult
    {
        return DeliveryResult::failure(
            $this->name,
            [sprintf('Delivery deferred for %s.', $message->recipient->email)]
        );
    }
}
