<?php

declare(strict_types=1);

namespace MailQueue\Adapters\Symfony\DependencyInjection;

use MailQueue\Processing\QueueProcessor;
use MailQueue\Transport\PhpMailerTransport;
use MailQueue\Transport\ResendApiTransport;
use MailQueue\Transport\SendPulseApiTransport;
use Symfony\Component\Config\FileLocator;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Definition;
use Symfony\Component\DependencyInjection\Extension\Extension;
use Symfony\Component\DependencyInjection\Loader\PhpFileLoader;
use Symfony\Component\DependencyInjection\Reference;

class MailQueueExtension extends Extension
{
    public function load(array $configs, ContainerBuilder $container): void
    {
        $config = $this->processConfiguration(new Configuration(), $configs);

        $container->setParameter('mail_queue.tables.queue', $config['tables']['queue']);
        $container->setParameter('mail_queue.tables.log', $config['tables']['log']);
        $container->setParameter('mail_queue.processing.fallback_transport', $config['processing']['fallback_transport']);
        $container->setParameter('mail_queue.processing.stale_after_seconds', $config['processing']['stale_after_seconds']);
        $container->setParameter('mail_queue.cleanup.clear_send_logs_after_days', $config['cleanup']['clear_send_logs_after_days']);
        $container->setParameter('mail_queue.cleanup.delete_archived_messages_after_days', $config['cleanup']['delete_archived_messages_after_days']);
        $container->setParameter('mail_queue.cleanup.batch_size', $config['cleanup']['batch_size']);
        $container->setParameter('mail_queue.routing.routes', $config['routing']);

        $transportReferences = $this->registerTransports($config['transports'], $container);

        $loader = new PhpFileLoader($container, new FileLocator(__DIR__ . '/../Resources/config'));
        $loader->load('services.php');

        $container->getDefinition(QueueProcessor::class)->setArgument('$transports', $transportReferences);
    }

    public function getAlias(): string
    {
        return 'mail_queue';
    }

    /**
     * @param array<string, array{type: string, phpmailer: array<string, mixed>, resend_api: array<string, mixed>, sendpulse_api: array<string, mixed>}> $transports
     * @return array<string, Reference>
     */
    private function registerTransports(array $transports, ContainerBuilder $container): array
    {
        $references = [];

        foreach ($transports as $name => $transport) {
            $serviceId = sprintf('mail_queue.transport.%s', $name);
            $container->setDefinition($serviceId, $this->buildTransportDefinition($name, $transport));
            $references[$name] = new Reference($serviceId);
        }

        return $references;
    }

    /**
     * @param array{type: string, phpmailer: array<string, mixed>, resend_api: array<string, mixed>, sendpulse_api: array<string, mixed>} $transport
     */
    private function buildTransportDefinition(string $name, array $transport): Definition
    {
        return match ($transport['type']) {
            'phpmailer' => new Definition(PhpMailerTransport::class, [
                $name,
                $this->buildPhpMailerConfig($name, $transport['phpmailer']),
            ]),
            'resend_api' => new Definition(ResendApiTransport::class, $this->buildResendApiArguments($name, $transport['resend_api'])),
            'sendpulse_api' => new Definition(SendPulseApiTransport::class, $this->buildSendPulseApiArguments($name, $transport['sendpulse_api'])),
            default => throw new \InvalidArgumentException(sprintf('Unsupported mail_queue transport type "%s" for transport "%s".', $transport['type'], $name)),
        };
    }

    /**
     * @param array<string, mixed> $config
     * @return array<string, mixed>
     */
    private function buildPhpMailerConfig(string $transportName, array $config): array
    {
        return [
            'from' => $this->requireOption($transportName, 'phpmailer', $config, 'from'),
            'fromName' => $config['from_name'],
            'host' => $config['host'],
            'port' => $config['port'],
            'mailer' => $config['mailer'],
            'encryption' => $config['encryption'],
            'username' => $config['username'],
            'password' => $config['password'],
            'auth' => $config['auth'],
            'timeout' => $config['timeout'],
            'debug' => $config['debug'],
            'replyTo' => $config['reply_to'],
        ];
    }

    /**
     * @param array<string, mixed> $config
     * @return array<string, mixed>
     */
    private function buildResendApiArguments(string $transportName, array $config): array
    {
        return [
            '$apiKey' => $this->requireOption($transportName, 'resend_api', $config, 'api_key'),
            '$from' => $this->requireOption($transportName, 'resend_api', $config, 'from'),
            ...$this->commonApiArguments($transportName, $config),
        ];
    }

    /**
     * @param array<string, mixed> $config
     * @return array<string, mixed>
     */
    private function buildSendPulseApiArguments(string $transportName, array $config): array
    {
        return [
            '$clientId' => $this->requireOption($transportName, 'sendpulse_api', $config, 'client_id'),
            '$clientSecret' => $this->requireOption($transportName, 'sendpulse_api', $config, 'client_secret'),
            '$from' => $this->requireOption($transportName, 'sendpulse_api', $config, 'from'),
            ...$this->commonApiArguments($transportName, $config),
        ];
    }

    /**
     * Arguments shared by every HTTP API transport type beyond their own required fields.
     *
     * @param array<string, mixed> $config
     * @return array<string, mixed>
     */
    private function commonApiArguments(string $transportName, array $config): array
    {
        return [
            '$fromName' => $config['from_name'],
            '$endpoint' => $config['endpoint'],
            '$name' => $transportName,
            '$replyTo' => $config['reply_to'],
            '$timeout' => $config['timeout'],
        ];
    }

    /**
     * @param array<string, mixed> $config
     */
    private function requireOption(string $transportName, string $type, array $config, string $key): mixed
    {
        if (!isset($config[$key]) || $config[$key] === '') {
            throw new \InvalidArgumentException(sprintf(
                'mail_queue transport "%s" of type "%s" requires the "%s.%s" option.',
                $transportName,
                $type,
                $type,
                $key
            ));
        }

        return $config[$key];
    }
}
