<?php

declare(strict_types=1);

namespace MailQueue\Adapters\Yii;

use MailQueue\Message\EmailMessage;
use MailQueue\Message\Recipient;
use MailQueue\Queue\QueueEnqueuer;
use yii\base\InvalidConfigException;
use yii\di\Instance;
use yii\mail\BaseMailer;

class QueueMailer extends BaseMailer
{
    public $messageClass = QueueMessage::class;

    public QueueEnqueuer|string|array|null $enqueuer = null;
    public string $messageType = 'other';
    public int $priority = 3;
    /**
     * @var array<string, string>
     */
    public array $defaultHeaders = [];
    /**
     * @var array<string, mixed>
     */
    public array $defaultMeta = [];

    public function init(): void
    {
        parent::init();
        $this->enqueuer = Instance::ensure($this->enqueuer, QueueEnqueuer::class);
    }

    protected function sendMessage($message): bool
    {
        if (!$message instanceof QueueMessage) {
            throw new InvalidConfigException(sprintf(
                'QueueMailer expects instances of %s, %s given.',
                QueueMessage::class,
                get_debug_type($message)
            ));
        }

        $recipients = $this->collectRecipients($message);
        if ($recipients === []) {
            return false;
        }

        $subject = $message->getSubject();
        $htmlBody = $message->getHtmlBody();
        if ($htmlBody === '') {
            $htmlBody = nl2br(htmlspecialchars($message->getTextBody(), ENT_QUOTES | ENT_HTML5, $message->getCharset()));
        }

        $headers = $this->buildHeaders($message);
        $meta = $this->buildMeta($message);

        foreach ($recipients as $recipient) {
            $this->enqueuer->enqueue(new EmailMessage(
                recipient: $recipient,
                subject: $subject !== '' ? $subject : '(no subject)',
                htmlBody: $htmlBody !== '' ? $htmlBody : '&nbsp;',
                type: $this->messageType,
                priority: $this->priority,
                attachments: $message->attachments(),
                embeddedImages: $message->embeddedImages(),
                headers: $headers,
                meta: $meta,
            ));
        }

        return true;
    }

    /**
     * @return list<Recipient>
     */
    private function collectRecipients(QueueMessage $message): array
    {
        $recipients = [];
        $seen = [];

        foreach ([$message->getTo(), $message->getCc(), $message->getBcc()] as $group) {
            foreach ($this->normalizeAddresses($group) as $email => $name) {
                $normalizedEmail = strtolower($email);
                if (isset($seen[$normalizedEmail])) {
                    continue;
                }

                $recipients[] = new Recipient($email, $name);
                $seen[$normalizedEmail] = true;
            }
        }

        return $recipients;
    }

    /**
     * @return array<string, string>
     */
    private function buildHeaders(QueueMessage $message): array
    {
        $headers = $this->defaultHeaders;
        $replyTo = $this->normalizeAddresses($message->getReplyTo());
        if ($replyTo !== []) {
            $headers['Reply-To'] = $this->formatAddressHeader($replyTo);
        }

        return $headers;
    }

    /**
     * @return array<string, mixed>
     */
    private function buildMeta(QueueMessage $message): array
    {
        return $this->defaultMeta + [
            'yii2' => [
                'from' => $message->getFrom(),
                'replyTo' => $message->getReplyTo(),
                'to' => $message->getTo(),
                'cc' => $message->getCc(),
                'bcc' => $message->getBcc(),
            ],
        ];
    }

    /**
     * @param string|array $addresses
     * @return array<string, string>
     */
    private function normalizeAddresses($addresses): array
    {
        if ($addresses === null || $addresses === '') {
            return [];
        }

        if (is_string($addresses)) {
            return [$addresses => ''];
        }

        $normalized = [];
        foreach ($addresses as $key => $value) {
            if (is_int($key)) {
                $normalized[(string) $value] = '';
                continue;
            }

            $normalized[(string) $key] = (string) $value;
        }

        return $normalized;
    }

    /**
     * @param array<string, string> $addresses
     */
    private function formatAddressHeader(array $addresses): string
    {
        return implode(', ', array_map(
            static fn (string $name, string $email): string => $name !== '' ? sprintf('%s <%s>', $name, $email) : $email,
            $addresses,
            array_keys($addresses)
        ));
    }
}
