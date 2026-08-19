<?php

declare(strict_types=1);

namespace MailQueue\Tests\Transport;

use MailQueue\Message\Attachment;
use MailQueue\Message\EmailMessage;
use MailQueue\Message\EmbeddedImage;
use MailQueue\Message\Recipient;
use MailQueue\Tests\Support\MailerConfigurationCaptured;
use MailQueue\Transport\PhpMailerTransport;
use PHPMailer\PHPMailer\PHPMailer;
use PHPUnit\Framework\Attributes\TestDox;
use PHPUnit\Framework\TestCase;

class PhpMailerTransportTest extends TestCase
{
    private const BASE_CONFIG = [
        'from' => 'shop@example.com',
        'fromName' => 'Shop',
        'mailer' => 'smtp',
    ];

    #[TestDox('Missing attachment file fails delivery without attempting to send')]
    public function testMissingAttachmentFailsWithoutSending(): void
    {
        $transport = new PhpMailerTransport('primary', self::BASE_CONFIG);

        $result = $transport->send(new EmailMessage(
            recipient: new Recipient('user@example.com'),
            subject: 'Welcome',
            htmlBody: '<p>Hello</p>',
            attachments: [new Attachment('/nonexistent/invoice.pdf')],
        ));

        self::assertFalse($result->successful);
        self::assertStringContainsString('Attachment not found', implode(' ', $result->log));
    }

    #[TestDox('Missing embedded image file fails delivery without attempting to send')]
    public function testMissingEmbeddedImageFailsWithoutSending(): void
    {
        $transport = new PhpMailerTransport('primary', self::BASE_CONFIG);

        $result = $transport->send(new EmailMessage(
            recipient: new Recipient('user@example.com'),
            subject: 'Welcome',
            htmlBody: '<p>Hello</p>',
            embeddedImages: [new EmbeddedImage('/nonexistent/logo.png', 'logo')],
        ));

        self::assertFalse($result->successful);
        self::assertStringContainsString('Embedded image not found', implode(' ', $result->log));
    }

    #[TestDox('Message data is mapped onto the underlying PHPMailer instance before delivery is attempted')]
    public function testMessageIsMappedOntoPhpMailerBeforeSending(): void
    {
        $captured = null;

        $transport = new PhpMailerTransport(
            'primary',
            self::BASE_CONFIG,
            function (PHPMailer $mailer) use (&$captured): void {
                $captured = $mailer;

                // Abort before PhpMailerTransport calls $mailer->send(), so the
                // test never performs real network I/O.
                throw new MailerConfigurationCaptured();
            },
        );

        try {
            $transport->send(new EmailMessage(
                recipient: new Recipient('user@example.com', 'User'),
                subject: 'Welcome',
                htmlBody: '<p>Hello</p>',
                headers: ['X-Test' => 'value'],
            ));

            self::fail('Expected the configureMailer callback to short-circuit before delivery was attempted.');
        } catch (MailerConfigurationCaptured) {
        }

        self::assertInstanceOf(PHPMailer::class, $captured);
        self::assertSame('shop@example.com', $captured->From);
        self::assertSame('Shop', $captured->FromName);
        self::assertSame('Welcome', $captured->Subject);
        self::assertSame('<p>Hello</p>', $captured->Body);
        self::assertCount(1, $captured->getToAddresses());
        self::assertSame('user@example.com', $captured->getToAddresses()[0][0]);
        self::assertSame([['X-Test', 'value']], $captured->getCustomHeaders());
    }

    #[TestDox('CC/BCC recipients are mapped onto the underlying PHPMailer instance')]
    public function testCcAndBccAreMappedOntoPhpMailer(): void
    {
        $captured = null;

        $transport = new PhpMailerTransport(
            'primary',
            self::BASE_CONFIG,
            function (PHPMailer $mailer) use (&$captured): void {
                $captured = $mailer;

                throw new MailerConfigurationCaptured();
            },
        );

        try {
            $transport->send(new EmailMessage(
                recipient: new Recipient('user@example.com', 'User'),
                subject: 'Welcome',
                htmlBody: '<p>Hello</p>',
                cc: [new Recipient('manager@example.com', 'Manager')],
                bcc: [new Recipient('audit@example.com')],
            ));

            self::fail('Expected the configureMailer callback to short-circuit before delivery was attempted.');
        } catch (MailerConfigurationCaptured) {
        }

        self::assertInstanceOf(PHPMailer::class, $captured);
        self::assertCount(1, $captured->getCcAddresses());
        self::assertSame('manager@example.com', $captured->getCcAddresses()[0][0]);
        self::assertSame('Manager', $captured->getCcAddresses()[0][1]);
        self::assertCount(1, $captured->getBccAddresses());
        self::assertSame('audit@example.com', $captured->getBccAddresses()[0][0]);
    }

    #[TestDox('Transport name is returned as configured')]
    public function testName(): void
    {
        $transport = new PhpMailerTransport('gmail', self::BASE_CONFIG);

        self::assertSame('gmail', $transport->name());
    }
}
