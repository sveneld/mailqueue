<?php

declare(strict_types=1);

namespace MailQueue\Tests\Processing;

use MailQueue\Message\EmailMessage;
use MailQueue\Message\Recipient;
use MailQueue\Processing\QueueProcessor;
use MailQueue\Routing\ConfigurableTransportResolver;
use MailQueue\Routing\TransportRoute;
use MailQueue\Tests\Support\CreatesInMemoryDatabase;
use MailQueue\Tests\Support\FakeTransport;
use PHPUnit\Framework\Attributes\TestDox;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;

class QueueProcessorTest extends TestCase
{
    use CreatesInMemoryDatabase;

    #[TestDox('Queue processor falls back to the next transport and archives the message')]
    public function testProcessorFallsBackToNextTransportAndArchivesMessage(): void
    {
        $storage = $this->createStorage($pdo);
        $storage->enqueueMessage(new EmailMessage(
            new Recipient('user@example.com', 'User'),
            'Subject',
            '<strong>Body</strong>',
            'registration',
            3
        ));

        $processor = new QueueProcessor(
            storage: $storage,
            resolver: new ConfigurableTransportResolver($storage, [
                new TransportRoute('primary', 10),
                new TransportRoute('secondary', 20),
            ]),
            transports: [
                'primary' => new FakeTransport('primary', false, ['primary failed']),
                'secondary' => new FakeTransport('secondary', true, ['secondary sent']),
            ],
            logger: new NullLogger(),
        );

        $report = $processor->process(5);

        self::assertSame(1, $report->processed());
        self::assertSame(1, $report->sent());
        self::assertSame(0, $report->released());
        self::assertSame(0, (int) $this->queryOrFail($pdo, 'SELECT COUNT(*) FROM mail')->fetchColumn());
        self::assertSame(1, (int) $this->queryOrFail($pdo, 'SELECT COUNT(*) FROM mail_log')->fetchColumn());
        self::assertSame('secondary', (string) $this->queryOrFail($pdo, 'SELECT send_type FROM mail_log LIMIT 1')->fetchColumn());
    }

    #[TestDox('Queue processor requeues the message when all transports fail')]
    public function testProcessorRequeuesMessageWhenAllTransportsFail(): void
    {
        $storage = $this->createStorage($pdo);
        $storage->enqueueMessage(new EmailMessage(
            new Recipient('user@example.com', 'User'),
            'Subject',
            '<strong>Body</strong>',
            'registration',
            3
        ));

        $processor = new QueueProcessor(
            storage: $storage,
            resolver: new ConfigurableTransportResolver($storage, [
                new TransportRoute('primary', 10),
            ]),
            transports: [
                'primary' => new FakeTransport('primary', false, ['primary failed']),
            ],
            logger: new NullLogger(),
            fallbackTransport: null,
        );

        $report = $processor->process(5);

        self::assertSame(1, $report->processed());
        self::assertSame(0, $report->sent());
        self::assertSame(1, $report->released());
        self::assertSame('new', (string) $this->queryOrFail($pdo, 'SELECT status FROM mail LIMIT 1')->fetchColumn());
        self::assertSame(0, (int) $this->queryOrFail($pdo, 'SELECT COUNT(*) FROM mail_log')->fetchColumn());
    }
}
