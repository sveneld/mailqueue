<?php

declare(strict_types=1);

namespace MailQueue\Content;

use MailQueue\Message\EmbeddedImage;
use MailQueue\Message\PreparedHtmlContent;

class HtmlInlineImagePreparer
{
    private readonly ?string $projectRoot;

    public function __construct(
        private readonly ?string $siteUrl = null,
        ?string $projectDir = null,
    ) {
        $this->projectRoot = $projectDir !== null ? realpath($projectDir) ?: null : null;
    }

    /**
     * @param list<EmbeddedImage> $images
     */
    public function prepare(string $html, array $images = []): PreparedHtmlContent
    {
        $embeddedImages = [];

        foreach ($images as $image) {
            $embeddedImages[$image->name] = $image;
        }

        $preparedHtml = preg_replace_callback(
            '~<img\b([^>]*)\bsrc=(["\'])([^"\']+)\2([^>]*)>~i',
            function (array $matches) use (&$embeddedImages): string {
                $source = html_entity_decode($matches[3], ENT_QUOTES | ENT_HTML5, 'UTF-8');
                $resolved = $this->resolveSourcePath($source);
                if ($resolved === null) {
                    return $matches[0];
                }

                $contentId = pathinfo($resolved, PATHINFO_FILENAME) . '-' . substr(sha1($resolved), 0, 12);
                if (!isset($embeddedImages[$contentId])) {
                    $embeddedImages[$contentId] = new EmbeddedImage(
                        path: $resolved,
                        name: $contentId,
                    );
                }

                return sprintf('<img%s src="cid:%s"%s>', $matches[1], $contentId, $matches[4]);
            },
            $html
        ) ?? $html;

        return new PreparedHtmlContent($preparedHtml, array_values($embeddedImages));
    }

    private function resolveSourcePath(string $source): ?string
    {
        if ($source === '' || str_starts_with($source, 'cid:') || str_starts_with($source, 'data:')) {
            return null;
        }

        if ($this->projectRoot === null) {
            return null;
        }

        $relativePath = $this->extractRelativePath($source);
        if ($relativePath === null) {
            return null;
        }

        $candidate = $this->projectRoot . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $relativePath);
        $resolved = realpath($candidate);
        if ($resolved === false || !is_file($resolved) || !$this->isPathInsideProjectRoot($resolved) || !$this->isSupportedImagePath($resolved)) {
            return null;
        }

        return $resolved;
    }

    private function extractRelativePath(string $source): ?string
    {
        $normalizedSource = trim($source);
        if ($normalizedSource === '') {
            return null;
        }

        if ($this->siteUrl !== null && str_starts_with($normalizedSource, $this->siteUrl)) {
            $normalizedSource = substr($normalizedSource, strlen($this->siteUrl));
        } elseif (preg_match('~^[a-z][a-z0-9+.-]*://~i', $normalizedSource) === 1) {
            return null;
        }

        $path = parse_url($normalizedSource, PHP_URL_PATH);
        if (!is_string($path) || $path === '' || !str_starts_with($path, '/')) {
            return null;
        }

        $relativePath = ltrim($path, '/');
        if ($relativePath === '' || preg_match('~(^|/)\.\.?(?:/|$)~', $relativePath) === 1) {
            return null;
        }

        return $relativePath;
    }

    private function isPathInsideProjectRoot(string $path): bool
    {
        if ($this->projectRoot === null) {
            return false;
        }

        $prefix = $this->projectRoot . DIRECTORY_SEPARATOR;

        return $path === $this->projectRoot || str_starts_with($path, $prefix);
    }

    private function isSupportedImagePath(string $path): bool
    {
        return in_array(
            strtolower(pathinfo($path, PATHINFO_EXTENSION)),
            ['jpg', 'jpeg', 'png', 'gif', 'svg', 'webp'],
            true
        );
    }
}
