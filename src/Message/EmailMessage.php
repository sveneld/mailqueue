<?php

declare(strict_types=1);

namespace MailQueue\Message;

use DateTimeImmutable;
use MailQueue\Support\Scalars;

readonly class EmailMessage
{
    /**
     * @param list<Attachment> $attachments
     * @param list<EmbeddedImage> $embeddedImages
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
        $attachmentsPayload = self::decodeAttachmentsPayload(Scalars::string($row['attachments'] ?? null, '[]'));
        $attachmentPaths = Scalars::array($attachmentsPayload['attachments'] ?? $attachmentsPayload['attachment'] ?? []);
        $imagePayloads = Scalars::array($attachmentsPayload['images'] ?? []);

        return new self(
            recipient: new Recipient(
                Scalars::string($row['recipient_email'] ?? null),
                Scalars::string($row['recipient_name'] ?? null)
            ),
            subject: Scalars::string($row['subject'] ?? null),
            htmlBody: Scalars::string($row['body'] ?? null),
            type: Scalars::string($row['type'] ?? null, 'other'),
            priority: Scalars::int($row['priority'] ?? null),
            attachments: array_map(
                static fn (string $path): Attachment => new Attachment($path),
                array_values(array_map(Scalars::string(...), array_filter($attachmentPaths, 'is_scalar')))
            ),
            embeddedImages: array_map(
                static fn (array $image): EmbeddedImage => EmbeddedImage::fromArray($image),
                array_values(array_filter($imagePayloads, 'is_array'))
            ),
            headers: Scalars::stringMap($attachmentsPayload['headers'] ?? null),
            meta: Scalars::stringKeyedArray($attachmentsPayload['meta'] ?? null),
            queueId: isset($row['autoincrement_id']) ? Scalars::int($row['autoincrement_id']) : null,
            addedAt: isset($row['add_date']) ? new DateTimeImmutable(Scalars::string($row['add_date'])) : null,
            claimedAt: isset($row['claimed_at']) ? new DateTimeImmutable(Scalars::string($row['claimed_at'])) : null,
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
            // Раніше тут стояв html_entity_decode($this->htmlBody, ...) - мовчки
            // розкодовував будь-які HTML-сутності, які викликач навмисно
            // залишив у тілі (напр. щоб показати "<b>" як буквальний текст, а
            // не реальний тег). Це ніде не документувалось, не
            // компенсувалось при читанні (fromQueueRow() просто бере 'body'
            // як є) і зачіпало кожен enqueue(), включно з прикладом у README.
            // Тепер htmlBody зберігається так, як його передав викликач, без
            // прихованих трансформацій.
            'body' => $this->htmlBody,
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
            'headers' => $this->headers,
            'meta' => $this->meta,
        ], JSON_THROW_ON_ERROR);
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
