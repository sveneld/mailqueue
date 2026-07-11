<?php

declare(strict_types=1);

namespace MailQueue\Adapters\Symfony;

use MailQueue\Adapters\Symfony\DependencyInjection\MailQueueExtension;
use Symfony\Component\DependencyInjection\Extension\ExtensionInterface;
use Symfony\Component\HttpKernel\Bundle\Bundle;

class MailQueueBundle extends Bundle
{
    protected function getContainerExtensionClass(): string
    {
        return MailQueueExtension::class;
    }

    public function getContainerExtension(): ?ExtensionInterface
    {
        $extension = $this->extension ??= new MailQueueExtension();

        return $extension === false ? null : $extension;
    }
}
