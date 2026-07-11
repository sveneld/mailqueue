<?php

declare(strict_types=1);

namespace MailQueue\Tests\Adapters\Symfony\Command;

use MailQueue\Adapters\Symfony\Command\ProcessMailQueueCommand;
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
use Symfony\Component\Console\Tester\CommandTester;

class ProcessMailQueueCommandTest extends TestCase
{
    use CreatesInMemoryDatabase;

    #[TestDox('Symfony mailqueue command processes queued messages and prints a summary')]
    public function testCommandProcessesQueueAndPrintsSummary(): void
    {
        $storage = $this->createStorage();
        $storage->enqueueMessage(new EmailMessage(
            new Recipient('user@example.com', 'User'),
            'Subject',
            '<strong>Body</strong>',
            'registration',
            3
        ));

        $worker = new QueueWorker(
            new QueueProcessor(
                storage: $storage,
                resolver: new ConfigurableTransportResolver($storage, [new TransportRoute('primary', 10)]),
                transports: ['primary' => new FakeTransport('primary', true)],
                logger: new NullLogger(),
            ),
            new MailLogCleanup($storage),
        );

        $tester = new CommandTester(new ProcessMailQueueCommand($worker));
        $exitCode = $tester->execute(['--limit' => '5']);

        self::assertSame(0, $exitCode);
        self::assertStringContainsString('Processed: 1, sent: 1, deferred: 0, logs cleared: 0, logs deleted: 0', $tester->getDisplay());
    }

    #[TestDox('Symfony mailqueue command rejects non-positive limits')]
    public function testCommandRejectsInvalidLimit(): void
    {
        $storage = $this->createStorage();
        $worker = new QueueWorker(
            new QueueProcessor(
                storage: $storage,
                resolver: new ConfigurableTransportResolver($storage, [new TransportRoute('primary', 10)]),
                transports: ['primary' => new FakeTransport('primary', true)],
                logger: new NullLogger(),
            ),
            new MailLogCleanup($storage),
        );

        $tester = new CommandTester(new ProcessMailQueueCommand($worker));
        $exitCode = $tester->execute(['--limit' => '0']);

        self::assertSame(2, $exitCode);
        self::assertStringContainsString('must be greater than zero', $tester->getDisplay());
    }
}
