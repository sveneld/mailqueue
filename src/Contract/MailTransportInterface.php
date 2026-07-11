<?php

declare(strict_types=1);

namespace MailQueue\Contract;

use MailQueue\Message\DeliveryResult;
use MailQueue\Message\EmailMessage;

interface MailTransportInterface
{
    public function name(): string;

    public function send(EmailMessage $message): DeliveryResult;
}
