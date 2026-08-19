<?php

declare(strict_types=1);

namespace MailQueue\Message;

use MailQueue\Support\Scalars;
use Symfony\Component\Mime\MimeTypes;

readonly class EmbeddedImage
{
    public string $path;
    public string $name;
    public string $fileName;
    public string $encoding;
    public string $mimeType;

    public function __construct(
        string $path,
        string $name,
        ?string $fileName = null,
        string $encoding = 'base64',
        ?string $mimeType = null,
    ) {
        if ($path === '' || $name === '') {
            throw new \InvalidArgumentException('Embedded image path and name can not be empty.');
        }

        $this->path = $path;
        $this->name = $name;
        $this->fileName = $fileName ?? basename($path);
        $this->encoding = $encoding;
        $this->mimeType = $mimeType ?? self::detectMimeType($path);
    }

    /**
     * @param array<string, mixed> $data
     */
    public static function fromArray(array $data): self
    {
        return new self(
            path: Scalars::string($data['path'] ?? null),
            name: Scalars::string($data['name'] ?? null),
            fileName: isset($data['filename']) ? Scalars::string($data['filename']) : null,
            encoding: isset($data['encoding']) ? Scalars::string($data['encoding'], 'base64') : 'base64',
            mimeType: isset($data['mimetype']) ? Scalars::string($data['mimetype']) : null,
        );
    }

    /**
     * @return array{path: string, name: string, filename: string, encoding: string, mimetype: string}
     */
    public function toArray(): array
    {
        return [
            'path' => $this->path,
            'name' => $this->name,
            'filename' => $this->fileName,
            'encoding' => $this->encoding,
            'mimetype' => $this->mimeType,
        ];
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
