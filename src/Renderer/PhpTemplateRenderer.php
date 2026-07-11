<?php

declare(strict_types=1);

namespace MailQueue\Renderer;

use MailQueue\Contract\TemplateRendererInterface;

class PhpTemplateRenderer implements TemplateRendererInterface
{
    private readonly string $basePath;

    public function __construct(string $basePath)
    {
        $resolvedBasePath = realpath($basePath);
        if ($resolvedBasePath === false || !is_dir($resolvedBasePath)) {
            throw new \RuntimeException(sprintf('Template base path not found: %s', $basePath));
        }

        $this->basePath = rtrim($resolvedBasePath, DIRECTORY_SEPARATOR);
    }

    public function render(string $template, array $parameters = [], ?string $layout = null): string
    {
        $content = $this->renderFile($this->resolvePath($template), $parameters);

        if ($layout === null) {
            return $content;
        }

        return $this->renderFile($this->resolvePath($layout), $parameters + ['content' => $content]);
    }

    /**
     * @param array<string, mixed> $parameters
     */
    private function renderFile(string $path, array $parameters): string
    {
        if (!is_file($path)) {
            throw new \RuntimeException(sprintf('Template not found: %s', $path));
        }

        extract($parameters, EXTR_SKIP);

        ob_start();
        include $path;

        return (string) ob_get_clean();
    }

    private function resolvePath(string $template): string
    {
        if ($template === '' || str_contains($template, "\0")) {
            throw new \RuntimeException('Template name can not be empty or contain null bytes.');
        }

        $candidate = $this->basePath . DIRECTORY_SEPARATOR . ltrim($template, DIRECTORY_SEPARATOR);
        $resolved = realpath($candidate);
        if ($resolved === false || !is_file($resolved)) {
            throw new \RuntimeException(sprintf('Template not found: %s', $candidate));
        }

        $basePrefix = $this->basePath . DIRECTORY_SEPARATOR;
        if ($resolved !== $this->basePath && !str_starts_with($resolved, $basePrefix)) {
            throw new \RuntimeException(sprintf('Template path escapes base directory: %s', $template));
        }

        return $resolved;
    }
}
