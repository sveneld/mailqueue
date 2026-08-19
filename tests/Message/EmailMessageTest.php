<?php

declare(strict_types=1);

namespace MailQueue\Tests\Message;

use MailQueue\Message\Attachment;
use MailQueue\Message\EmailMessage;
use MailQueue\Message\EmbeddedImage;
use MailQueue\Message\Recipient;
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
        $attachments = json_decode($payload['attachments'], true, 512, JSON_THROW_ON_ERROR);

        self::assertSame(['/tmp/invoice.pdf'], $attachments['attachment']);
        self::assertSame(['/tmp/invoice.pdf'], $attachments['attachments']);
        self::assertSame('logo', $attachments['images'][0]['name']);
        self::assertSame('1', $attachments['headers']['X-Test']);
        self::assertSame('frontend', $attachments['meta']['source']);
    }

    #[TestDox('CC/BCC recipients survive a queue round trip through the attachments JSON payload')]
    public function testCcAndBccSurviveQueueRoundTrip(): void
    {
        $message = new EmailMessage(
            recipient: new Recipient('user@example.com', 'User'),
            subject: 'Subject',
            htmlBody: '<strong>Hello</strong>',
            cc: [new Recipient('manager@example.com', 'Manager')],
            bcc: [new Recipient('audit@example.com')],
        );

        $payload = $message->toQueueRecord();
        $restored = EmailMessage::fromQueueRow([
            'recipient_email' => $message->recipient->email,
            'recipient_name' => $message->recipient->name,
            'subject' => $payload['subject'],
            'body' => $payload['body'],
            'attachments' => $payload['attachments'],
        ]);

        self::assertCount(1, $restored->cc);
        self::assertSame('manager@example.com', $restored->cc[0]->email);
        self::assertSame('Manager', $restored->cc[0]->name);
        self::assertCount(1, $restored->bcc);
        self::assertSame('audit@example.com', $restored->bcc[0]->email);
        self::assertSame('', $restored->bcc[0]->name);
    }

    #[TestDox('A queue row without cc/bcc keys restores empty cc/bcc lists')]
    public function testMissingCcAndBccKeysRestoreAsEmptyLists(): void
    {
        $message = EmailMessage::fromQueueRow([
            'recipient_email' => 'user@example.com',
            'recipient_name' => 'User',
            'subject' => 'Welcome',
            'body' => '<p>Hello</p>',
            'attachments' => json_encode(['attachment' => []], JSON_THROW_ON_ERROR),
        ]);

        self::assertSame([], $message->cc);
        self::assertSame([], $message->bcc);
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
