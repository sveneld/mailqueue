<?php

declare(strict_types=1);

namespace MailQueue\Message;

use DateTimeImmutable;

readonly class EmailMessage
{
    /**
     * @param list<Attachment> $attachments
     * @param list<EmbeddedImage> $embeddedImages
     * @param list<Recipient> $cc
     * @param list<Recipient> $bcc
     * @param array<string, string> $headers
     * @param array<string, mixed> $meta
     */
    public function __construct(
        public Recipient $recipient,
        public string $subject,
        public string $htmlBody,
        public string $type = 'other',
        public int $priority = 3,
        public array $attachments = [],
        public array $embeddedImages = [],
        public array $cc = [],
        public array $bcc = [],
        public array $headers = [],
        public array $meta = [],
        public ?int $queueId = null,
        public ?DateTimeImmutable $addedAt = null,
        public ?DateTimeImmutable $claimedAt = null,
    ) {
        if ($subject === '') {
            throw new \InvalidArgumentException('Subject can not be empty.');
        }

        if ($htmlBody === '') {
            throw new \InvalidArgumentException('HTML body can not be empty.');
        }
    }

    /**
     * @param array<string, mixed> $row
     */
    public static function fromQueueRow(array $row): self
    {
        $attachmentsPayload = self::decodeAttachmentsPayload((string) ($row['attachments'] ?? '[]'));
        $attachmentPaths = $attachmentsPayload['attachments'] ?? $attachmentsPayload['attachment'] ?? [];
        $imagePayloads = $attachmentsPayload['images'] ?? [];
        $ccPayloads = $attachmentsPayload['cc'] ?? [];
        $bccPayloads = $attachmentsPayload['bcc'] ?? [];

        return new self(
            recipient: new Recipient(
                (string) ($row['recipient_email'] ?? ''),
                (string) ($row['recipient_name'] ?? '')
            ),
            subject: (string) ($row['subject'] ?? ''),
            htmlBody: (string) ($row['body'] ?? ''),
            type: (string) ($row['type'] ?? 'other'),
            priority: (int) ($row['priority'] ?? 0),
            attachments: array_map(
                static fn (string $path): Attachment => new Attachment($path),
                array_values(is_array($attachmentPaths) ? $attachmentPaths : [])
            ),
            embeddedImages: array_map(
                static fn (array $image): EmbeddedImage => EmbeddedImage::fromArray($image),
                is_array($imagePayloads) ? array_values(array_filter($imagePayloads, 'is_array')) : []
            ),
            cc: self::recipientsFromPayload($ccPayloads),
            bcc: self::recipientsFromPayload($bccPayloads),
            headers: is_array($attachmentsPayload['headers'] ?? null) ? $attachmentsPayload['headers'] : [],
            meta: is_array($attachmentsPayload['meta'] ?? null) ? $attachmentsPayload['meta'] : [],
            queueId: isset($row['autoincrement_id']) ? (int) $row['autoincrement_id'] : null,
            addedAt: isset($row['add_date']) ? new DateTimeImmutable((string) $row['add_date']) : null,
            claimedAt: isset($row['claimed_at']) ? new DateTimeImmutable((string) $row['claimed_at']) : null,
        );
    }

    /**
     * @return array{recipient_email: string, recipient_name: string, subject: string, body: string, type: string, attachments: string, priority: string}
     */
    public function toQueueRecord(): array
    {
        return [
            'recipient_email' => $this->recipient->email,
            'recipient_name' => $this->recipient->name,
            'subject' => $this->subject,
            'body' => html_entity_decode($this->htmlBody, ENT_QUOTES | ENT_HTML5, 'UTF-8'),
            'type' => $this->type,
            'attachments' => $this->toAttachmentsPayload(),
            'priority' => (string) $this->priority,
        ];
    }

    public function toAttachmentsPayload(): string
    {
        $attachmentPaths = array_map(
            static fn (Attachment $attachment): string => $attachment->path,
            $this->attachments
        );

        return json_encode([
            'attachment' => $attachmentPaths,
            'attachments' => $attachmentPaths,
            'images' => array_map(
                static fn (EmbeddedImage $image): array => $image->toArray(),
                $this->embeddedImages
            ),
            'cc' => self::recipientsToPayload($this->cc),
            'bcc' => self::recipientsToPayload($this->bcc),
            'headers' => $this->headers,
            'meta' => $this->meta,
        ], JSON_THROW_ON_ERROR);
    }

    /**
     * @param list<Recipient> $recipients
     * @return list<array{email: string, name: string}>
     */
    private static function recipientsToPayload(array $recipients): array
    {
        return array_map(
            static fn (Recipient $recipient): array => ['email' => $recipient->email, 'name' => $recipient->name],
            $recipients
        );
    }

    /**
     * @param mixed $payload
     * @return list<Recipient>
     */
    private static function recipientsFromPayload(mixed $payload): array
    {
        if (!is_array($payload)) {
            return [];
        }

        $recipients = [];
        foreach ($payload as $entry) {
            if (is_array($entry) && isset($entry['email'])) {
                $recipients[] = new Recipient((string) $entry['email'], (string) ($entry['name'] ?? ''));
            }
        }

        return $recipients;
    }

    /**
     * @return array<string, mixed>
     */
    private static function decodeAttachmentsPayload(string $payload): array
    {
        if ($payload === '') {
            return [];
        }

        $decoded = json_decode($payload, true);

        return is_array($decoded) ? $decoded : [];
    }
}
