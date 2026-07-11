<?php

declare(strict_types=1);

namespace MailQueue\Tests\Adapters\Yii\Console;

use MailQueue\Adapters\Yii\Console\ProcessMailQueueController;
use MailQueue\Maintenance\MailLogCleanup;
use MailQueue\Message\EmailMessage;
use MailQueue\Message\Recipient;
use MailQueue\Processing\QueueProcessor;
use MailQueue\Processing\QueueWorker;
use MailQueue\Routing\ConfigurableTransportResolver;
use MailQueue\Routing\TransportRoute;
use MailQueue\Tests\Support\CreatesInMemoryDatabase;
use MailQueue\Tests\Support\FakeTransport;
use PHPUnit\Framework\Attributes\TestDox;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use yii\console\ExitCode;

class ProcessMailQueueControllerTest extends TestCase
{
    use CreatesInMemoryDatabase;

    #[TestDox('Yii queue controller processes queued messages and prints a summary')]
    public function testControllerProcessesQueueAndPrintsSummary(): void
    {
        $storage = $this->createStorage();
        $storage->enqueueMessage(new EmailMessage(
            new Recipient('user@example.com', 'User'),
            'Subject',
            '<strong>Body</strong>',
            'registration',
            3
        ));

        $controller = new ProcessMailQueueController([
            'worker' => new QueueWorker(
                new QueueProcessor(
                    storage: $storage,
                    resolver: new ConfigurableTransportResolver($storage, [new TransportRoute('primary', 10)]),
                    transports: ['primary' => new FakeTransport('primary', true)],
                    logger: new NullLogger(),
                ),
                new MailLogCleanup($storage),
            ),
        ]);

        $exitCode = $controller->actionIndex(5);

        self::assertSame(ExitCode::OK, $exitCode);
        self::assertStringContainsString('Processed: 1, sent: 1, deferred: 0', $controller->stdoutBuffer);
    }

    #[TestDox('Yii queue controller rejects non-positive limits')]
    public function testControllerRejectsInvalidLimit(): void
    {
        $storage = $this->createStorage();
        $controller = new ProcessMailQueueController([
            'worker' => new QueueWorker(
                new QueueProcessor(
                    storage: $storage,
                    resolver: new ConfigurableTransportResolver($storage, [new TransportRoute('primary', 10)]),
                    transports: ['primary' => new FakeTransport('primary', true)],
                    logger: new NullLogger(),
                ),
                new MailLogCleanup($storage),
            ),
        ]);

        $exitCode = $controller->actionIndex(0);

        self::assertSame(ExitCode::DATAERR, $exitCode);
        self::assertStringContainsString('greater than zero', $controller->stderrBuffer);
    }
}
