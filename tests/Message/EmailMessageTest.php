<?php

declare(strict_types=1);

namespace MailQueue\Tests\Message;

use MailQueue\Message\Attachment;
use MailQueue\Message\EmailMessage;
use MailQueue\Message\EmbeddedImage;
use MailQueue\Message\Recipient;
use MailQueue\Support\Scalars;
use PHPUnit\Framework\Attributes\TestDox;
use PHPUnit\Framework\TestCase;

class EmailMessageTest extends TestCase
{
    #[TestDox('Queue payload keeps both legacy and modern attachment keys')]
    public function testQueuePayloadContainsLegacyAndModernAttachmentKeys(): void
    {
        $message = new EmailMessage(
            recipient: new Recipient('user@example.com', 'User'),
            subject: 'Subject',
            htmlBody: '<strong>Hello</strong>',
            type: 'registration',
            priority: 3,
            attachments: [new Attachment('/tmp/invoice.pdf')],
            embeddedImages: [new EmbeddedImage('/tmp/logo.png', 'logo')],
            headers: ['X-Test' => '1'],
            meta: ['source' => 'frontend'],
        );

        $payload = $message->toQueueRecord();
        $attachments = Scalars::array(json_decode($payload['attachments'], true, 512, JSON_THROW_ON_ERROR));
        $images = Scalars::array($attachments['images'] ?? null);
        $firstImage = Scalars::stringKeyedArray($images[0] ?? null);
        $headers = Scalars::stringMap($attachments['headers'] ?? null);
        $meta = Scalars::stringKeyedArray($attachments['meta'] ?? null);

        self::assertSame(['/tmp/invoice.pdf'], Scalars::array($attachments['attachment'] ?? null));
        self::assertSame(['/tmp/invoice.pdf'], Scalars::array($attachments['attachments'] ?? null));
        self::assertSame('logo', $firstImage['name'] ?? null);
        self::assertSame('1', $headers['X-Test'] ?? null);
        self::assertSame('frontend', $meta['source'] ?? null);
    }

    #[TestDox('Email message can be restored from a legacy queue row')]
    public function testMessageCanBeRestoredFromLegacyQueueRow(): void
    {
        $message = EmailMessage::fromQueueRow([
            'autoincrement_id' => 42,
            'recipient_email' => 'user@example.com',
            'recipient_name' => 'User',
            'type' => 'registration',
            'subject' => 'Welcome',
            'body' => '<p>Hello</p>',
            'attachments' => json_encode([
                'attachment' => ['/tmp/manual.pdf'],
                'images' => [
                    [
                        'path' => '/tmp/logo.png',
                        'name' => 'logo',
                        'filename' => 'logo.png',
                        'encoding' => 'base64',
                        'mimetype' => 'image/png',
                    ],
                ],
                'headers' => ['X-Test' => 'value'],
                'meta' => ['source' => 'legacy'],
            ], JSON_THROW_ON_ERROR),
            'priority' => '2',
            'add_date' => '2026-07-11 10:00:00',
            'claimed_at' => '2026-07-11 10:01:00',
        ]);

        self::assertSame(42, $message->queueId);
        self::assertSame('user@example.com', $message->recipient->email);
        self::assertSame('/tmp/manual.pdf', $message->attachments[0]->path);
        self::assertSame('logo', $message->embeddedImages[0]->name);
        self::assertSame('value', $message->headers['X-Test']);
        self::assertSame('legacy', $message->meta['source']);
        self::assertSame('2026-07-11 10:01:00', $message->claimedAt?->format('Y-m-d H:i:s'));
    }
}
