<?php

declare(strict_types=1);

namespace MailQueue\Message;

use Symfony\Component\Mime\MimeTypes;

readonly class Attachment
{
    public string $path;
    public string $fileName;
    public string $mimeType;

    public function __construct(
        string $path,
        ?string $fileName = null,
        ?string $mimeType = null,
    ) {
        if ($path === '') {
            throw new \InvalidArgumentException('Attachment path can not be empty.');
        }

        $this->path = $path;
        $this->fileName = $fileName ?? basename($path);
        $this->mimeType = $mimeType ?? self::detectMimeType($path);
    }

    private static function detectMimeType(string $path): string
    {
        try {
            return MimeTypes::getDefault()->guessMimeType($path)
                ?? MimeTypes::getDefault()->getMimeTypes(pathinfo($path, PATHINFO_EXTENSION))[0]
                ?? 'application/octet-stream';
        } catch (\Throwable) {
            return MimeTypes::getDefault()->getMimeTypes(pathinfo($path, PATHINFO_EXTENSION))[0] ?? 'application/octet-stream';
        }
    }
}
