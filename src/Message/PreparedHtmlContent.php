<?php

declare(strict_types=1);

namespace MailQueue\Message;

readonly class PreparedHtmlContent
{
    /**
     * @param list<EmbeddedImage> $embeddedImages
     */
    public function __construct(
        public string $htmlBody,
        public array $embeddedImages = [],
    ) {
    }
}
