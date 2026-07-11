<?php

declare(strict_types=1);

namespace MailQueue\Contract;

interface TemplateRendererInterface
{
    /**
     * @param array<string, mixed> $parameters
     */
    public function render(string $template, array $parameters = [], ?string $layout = null): string;
}
