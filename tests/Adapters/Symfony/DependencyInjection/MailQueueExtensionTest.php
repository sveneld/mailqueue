<?php

declare(strict_types=1);

namespace MailQueue\Tests\Adapters\Symfony\DependencyInjection;

use MailQueue\Adapters\Symfony\DependencyInjection\MailQueueExtension;
use MailQueue\Processing\QueueProcessor;
use MailQueue\Transport\PhpMailerTransport;
use MailQueue\Transport\ResendApiTransport;
use MailQueue\Transport\SendPulseApiTransport;
use PHPUnit\Framework\Attributes\TestDox;
use PHPUnit\Framework\TestCase;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Reference;

class MailQueueExtensionTest extends TestCase
{
    #[TestDox('Symfony bundle extension maps routing cleanup and processing configuration into container parameters')]
    public function testExtensionLoadsConfigurationIntoContainerParameters(): void
    {
        $container = new ContainerBuilder();
        $extension = new MailQueueExtension();

        $extension->load([
            [
                'tables' => ['queue' => 'custom_mail', 'log' => 'custom_mail_log'],
                'processing' => ['fallback_transport' => 'resend', 'stale_after_seconds' => 120],
                'cleanup' => [
                    'clear_send_logs_after_days' => 10,
                    'delete_archived_messages_after_days' => 40,
                    'batch_size' => 50,
                ],
                'routing' => [
                    [
                        'transport' => 'resend',
                        'priority' => 5,
                        'domains' => ['example.com'],
                        'message_types' => ['billing'],
                        'hourly_limit' => 10,
                    ],
                ],
            ],
        ], $container);

        self::assertSame('custom_mail', $container->getParameter('mail_queue.tables.queue'));
        self::assertSame('custom_mail_log', $container->getParameter('mail_queue.tables.log'));
        self::assertSame('resend', $container->getParameter('mail_queue.processing.fallback_transport'));
        self::assertSame(120, $container->getParameter('mail_queue.processing.stale_after_seconds'));
        self::assertSame(10, $container->getParameter('mail_queue.cleanup.clear_send_logs_after_days'));
        self::assertSame(40, $container->getParameter('mail_queue.cleanup.delete_archived_messages_after_days'));
        self::assertSame(50, $container->getParameter('mail_queue.cleanup.batch_size'));
        self::assertSame([
            [
                'transport' => 'resend',
                'priority' => 5,
                'domains' => ['example.com'],
                'message_types' => ['billing'],
                'hourly_limit' => 10,
                'daily_limit' => 0,
                'monthly_limit' => 0,
            ],
        ], $container->getParameter('mail_queue.routing.routes'));
    }

    #[TestDox('Symfony bundle extension registers a transport service per configured type and wires them into QueueProcessor')]
    public function testExtensionRegistersConfiguredTransports(): void
    {
        $container = new ContainerBuilder();
        $extension = new MailQueueExtension();

        $extension->load([
            [
                'transports' => [
                    'gmail' => [
                        'type' => 'phpmailer',
                        'phpmailer' => ['from' => 'example@example.com', 'host' => 'smtp.example.com'],
                    ],
                    'resend' => [
                        'type' => 'resend_api',
                        'resend_api' => ['api_key' => 'secret-key', 'from' => 'example@example.com'],
                    ],
                    'sendpulse' => [
                        'type' => 'sendpulse_api',
                        'sendpulse_api' => ['client_id' => 'client-id', 'client_secret' => 'client-secret', 'from' => 'example@example.com'],
                    ],
                ],
            ],
        ], $container);

        $gmailDefinition = $container->getDefinition('mail_queue.transport.gmail');
        self::assertSame(PhpMailerTransport::class, $gmailDefinition->getClass());
        self::assertSame('gmail', $gmailDefinition->getArgument(0));
        self::assertSame([
            'from' => 'example@example.com',
            'fromName' => null,
            'host' => 'smtp.example.com',
            'port' => 25,
            'mailer' => 'smtp',
            'encryption' => null,
            'username' => null,
            'password' => null,
            'auth' => null,
            'timeout' => 300,
            'debug' => 0,
            'replyTo' => null,
        ], $gmailDefinition->getArgument(1));

        $resendDefinition = $container->getDefinition('mail_queue.transport.resend');
        self::assertSame(ResendApiTransport::class, $resendDefinition->getClass());
        self::assertSame('secret-key', $resendDefinition->getArgument('$apiKey'));
        self::assertSame('example@example.com', $resendDefinition->getArgument('$from'));
        self::assertSame('resend', $resendDefinition->getArgument('$name'));
        self::assertSame('https://api.resend.com', $resendDefinition->getArgument('$endpoint'));

        $sendPulseDefinition = $container->getDefinition('mail_queue.transport.sendpulse');
        self::assertSame(SendPulseApiTransport::class, $sendPulseDefinition->getClass());
        self::assertSame('client-id', $sendPulseDefinition->getArgument('$clientId'));
        self::assertSame('client-secret', $sendPulseDefinition->getArgument('$clientSecret'));
        self::assertSame('example@example.com', $sendPulseDefinition->getArgument('$from'));
        self::assertSame('sendpulse', $sendPulseDefinition->getArgument('$name'));
        self::assertSame('https://api.sendpulse.com', $sendPulseDefinition->getArgument('$endpoint'));

        $transportsArgument = $container->getDefinition(QueueProcessor::class)->getArgument('$transports');
        self::assertEquals([
            'gmail' => new Reference('mail_queue.transport.gmail'),
            'resend' => new Reference('mail_queue.transport.resend'),
            'sendpulse' => new Reference('mail_queue.transport.sendpulse'),
        ], $transportsArgument);
    }

    #[TestDox('Symfony bundle extension rejects a resend_api transport missing required options')]
    public function testExtensionRejectsResendApiTransportWithoutApiKey(): void
    {
        $container = new ContainerBuilder();
        $extension = new MailQueueExtension();

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('mail_queue transport "resend" of type "resend_api" requires the "resend_api.api_key" option.');

        $extension->load([
            [
                'transports' => [
                    'resend' => [
                        'type' => 'resend_api',
                        'resend_api' => ['from' => 'example@example.com'],
                    ],
                ],
            ],
        ], $container);
    }

    #[TestDox('Symfony bundle extension rejects a phpmailer transport missing the from address')]
    public function testExtensionRejectsPhpMailerTransportWithoutFromAddress(): void
    {
        $container = new ContainerBuilder();
        $extension = new MailQueueExtension();

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('mail_queue transport "gmail" of type "phpmailer" requires the "phpmailer.from" option.');

        $extension->load([
            [
                'transports' => [
                    'gmail' => [
                        'type' => 'phpmailer',
                        'phpmailer' => ['host' => 'smtp.example.com'],
                    ],
                ],
            ],
        ], $container);
    }

    #[TestDox('Symfony bundle extension rejects a sendpulse_api transport missing required options')]
    public function testExtensionRejectsSendPulseApiTransportWithoutClientSecret(): void
    {
        $container = new ContainerBuilder();
        $extension = new MailQueueExtension();

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('mail_queue transport "sendpulse" of type "sendpulse_api" requires the "sendpulse_api.client_secret" option.');

        $extension->load([
            [
                'transports' => [
                    'sendpulse' => [
                        'type' => 'sendpulse_api',
                        'sendpulse_api' => ['client_id' => 'client-id', 'from' => 'example@example.com'],
                    ],
                ],
            ],
        ], $container);
    }
}
