<?php

declare(strict_types=1);

namespace MailQueue\Tests\Transport;

use MailQueue\Message\EmailMessage;
use MailQueue\Message\Recipient;
use MailQueue\Transport\DeferredTransport;
use PHPUnit\Framework\Attributes\TestDox;
use PHPUnit\Framework\TestCase;

class DeferredTransportTest extends TestCase
{
    #[TestDox('Deferred transport always reports failure so the message is released back to the queue')]
    public function testSendAlwaysFails(): void
    {
        $transport = new DeferredTransport();
        $message = new EmailMessage(
            recipient: new Recipient('user@example.com', 'User'),
            subject: 'Subject',
            htmlBody: '<p>Body</p>',
        );

        $result = $transport->send($message);

        self::assertSame('deferred', $transport->name());
        self::assertFalse($result->successful);
        self::assertStringContainsString('user@example.com', $result->log[0]);
    }

    #[TestDox('Deferred transport name is configurable')]
    public function testCustomName(): void
    {
        $transport = new DeferredTransport('retry-later');

        self::assertSame('retry-later', $transport->name());
    }
}
