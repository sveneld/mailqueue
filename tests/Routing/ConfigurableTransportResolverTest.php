<?php

declare(strict_types=1);

namespace MailQueue\Tests\Routing;

use MailQueue\Message\EmailMessage;
use MailQueue\Message\Recipient;
use MailQueue\Routing\ConfigurableTransportResolver;
use MailQueue\Routing\TransportRoute;
use MailQueue\Tests\Support\CreatesInMemoryDatabase;
use PHPUnit\Framework\Attributes\TestDox;
use PHPUnit\Framework\TestCase;

class ConfigurableTransportResolverTest extends TestCase
{
    use CreatesInMemoryDatabase;

    #[TestDox('Transport resolver skips an exhausted transport and returns the next matching route')]
    public function testResolverSkipsExhaustedTransportAndUsesFallbackRoute(): void
    {
        $storage = $this->createStorage($pdo);
        $pdo->exec(
            "INSERT INTO mail_log (recipient_email, recipient_name, type, subject, body, attachments, priority, add_date, send_date, send_log, send_type)
             VALUES ('user@example.com', 'User', 'registration', 'Subject', '<p>Body</p>', '[]', '3', '2026-07-11 09:00:00', datetime('now', '-10 minutes'), '[]', 'sendpulse')"
        );

        $resolver = new ConfigurableTransportResolver($storage, [
            new TransportRoute('sendpulse', 10, [], [], hourlyLimit: 1),
            new TransportRoute('default', 20),
        ]);

        $routes = $resolver->resolveCandidates(new EmailMessage(
            new Recipient('user@example.com', 'User'),
            'Subject',
            '<strong>Body</strong>',
            'registration',
            3
        ));

        self::assertSame(['default'], $routes);
    }

    #[TestDox('Transport resolver prioritizes exact domain and message type rules before generic ones')]
    public function testResolverPrefersDomainSpecificTypedRoute(): void
    {
        $storage = $this->createStorage();
        $resolver = new ConfigurableTransportResolver($storage, [
            new TransportRoute('default', 30),
            new TransportRoute('gmail', 50, ['alg.com.ua'], ['internal']),
            new TransportRoute('sendpulse', 20),
        ]);

        $routes = $resolver->resolveCandidates(new EmailMessage(
            new Recipient('employee@alg.com.ua', 'Employee'),
            'Subject',
            '<strong>Body</strong>',
            'internal',
            3
        ));

        self::assertSame(['gmail', 'sendpulse', 'default'], $routes);
    }
}
