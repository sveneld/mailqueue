<?php

declare(strict_types=1);

namespace MailQueue\Transport;

use MailQueue\Message\Attachment;

trait HttpApiTransportSupport
{
    private function plainTextFromHtml(string $html): string
    {
        return trim(strip_tags(str_ireplace(['<br>', '<br/>', '<br />'], "\n", $html)));
    }

    /**
     * @param list<Attachment> $attachments
     * @return array{items: list<array{filename: string, content: string, mimeType: string}>, failed: list<string>}
     */
    private function readAttachments(array $attachments): array
    {
        $items = [];
        $errors = [];

        foreach ($attachments as $attachment) {
            if (!is_file($attachment->path)) {
                $errors[] = sprintf('Attachment not found: %s', $attachment->path);
                continue;
            }

            $content = file_get_contents($attachment->path);
            if ($content === false) {
                $errors[] = sprintf('Attachment can not be read: %s', $attachment->path);
                continue;
            }

            $items[] = [
                'filename' => $attachment->fileName,
                'content' => base64_encode($content),
                'mimeType' => $attachment->mimeType,
            ];
        }

        return ['items' => $items, 'failed' => $errors];
    }
}
