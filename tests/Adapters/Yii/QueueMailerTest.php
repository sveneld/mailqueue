<?php

declare(strict_types=1);

namespace MailQueue\Tests\Adapters\Yii;

use MailQueue\Adapters\Yii\QueueMailer;
use MailQueue\Message\EmailMessage;
use MailQueue\Queue\QueueEnqueuer;
use MailQueue\Tests\Support\InMemoryQueueStorage;
use PHPUnit\Framework\Attributes\TestDox;
use PHPUnit\Framework\TestCase;

class QueueMailerTest extends TestCase
{
    #[TestDox('Yii queue mailer enqueues one queue row per unique recipient across to cc and bcc')]
    public function testQueueMailerEnqueuesRecipientsFromMessageAddresses(): void
    {
        $storage = new InMemoryQueueStorage();
        $mailer = new QueueMailer([
            'enqueuer' => new QueueEnqueuer($storage),
            'messageType' => 'notification',
            'priority' => 2,
        ]);

        $message = $mailer->compose('welcome')
            ->setTo(['to@example.com' => 'To User'])
            ->setCc(['cc@example.com' => 'Cc User'])
            ->setBcc(['bcc@example.com' => 'Bcc User', 'to@example.com' => 'Duplicate'])
            ->setReplyTo(['reply@example.com' => 'Reply User'])
            ->setSubject('Welcome');

        self::assertTrue($message->send($mailer));

        $enqueued = $storage->enqueued();
        self::assertCount(3, $enqueued);
        self::assertContainsOnlyInstancesOf(EmailMessage::class, $enqueued);
        self::assertSame('notification', $enqueued[0]->type);
        self::assertSame(2, $enqueued[0]->priority);
        self::assertSame('Reply User <reply@example.com>', $enqueued[0]->headers['Reply-To']);
    }

    #[TestDox('Yii queue mailer falls back to HTML generated from the text body')]
    public function testQueueMailerBuildsHtmlBodyFromTextBodyWhenNeeded(): void
    {
        $storage = new InMemoryQueueStorage();
        $mailer = new QueueMailer([
            'enqueuer' => new QueueEnqueuer($storage),
        ]);

        $message = $mailer->compose()
            ->setTo('user@example.com')
            ->setSubject('Text only')
            ->setTextBody("Line 1\nLine 2");

        self::assertTrue($message->send($mailer));

        $enqueued = $storage->enqueued();
        self::assertCount(1, $enqueued);
        self::assertStringContainsString('Line 1<br', $enqueued[0]->htmlBody);
    }
}
