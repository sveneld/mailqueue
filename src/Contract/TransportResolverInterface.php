<?php

declare(strict_types=1);

namespace MailQueue\Contract;

use MailQueue\Message\EmailMessage;

interface TransportResolverInterface
{
    /**
     * @return list<string>
     */
    public function resolveCandidates(EmailMessage $message): array;
}
