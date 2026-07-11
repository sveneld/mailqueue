<?php

declare(strict_types=1);

use MailQueue\Adapters\Symfony\Command\ProcessMailQueueCommand;
use MailQueue\Contract\QueueStorageInterface;
use MailQueue\Contract\TransportResolverInterface;
use MailQueue\Maintenance\LogCleanupPolicy;
use MailQueue\Maintenance\MailLogCleanup;
use MailQueue\Processing\QueueProcessor;
use MailQueue\Processing\QueueWorker;
use MailQueue\Queue\DatabaseQueueStorage;
use MailQueue\Queue\QueueTableNames;
use MailQueue\Routing\ConfigurableTransportResolver;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;

return static function (ContainerConfigurator $container): void {
    $services = $container->services()
        ->defaults()
        ->autowire()
        ->autoconfigure();

    $services->set(QueueTableNames::class)
        ->arg('$queueTable', '%mail_queue.tables.queue%')
        ->arg('$logTable', '%mail_queue.tables.log%');

    $services->set(LogCleanupPolicy::class)
        ->arg('$clearSendLogsAfterDays', '%mail_queue.cleanup.clear_send_logs_after_days%')
        ->arg('$deleteArchivedMessagesAfterDays', '%mail_queue.cleanup.delete_archived_messages_after_days%')
        ->arg('$batchSize', '%mail_queue.cleanup.batch_size%');

    $services->set(DatabaseQueueStorage::class)
        ->arg('$allowUnsafeSingleConsumer', false);
    $services->alias(QueueStorageInterface::class, DatabaseQueueStorage::class);

    $services->set(ConfigurableTransportResolver::class)
        ->arg('$routes', '%mail_queue.routing.routes%');
    $services->alias(TransportResolverInterface::class, ConfigurableTransportResolver::class);

    $services->set(QueueProcessor::class)
        ->arg('$fallbackTransport', '%mail_queue.processing.fallback_transport%')
        ->arg('$staleAfterSeconds', '%mail_queue.processing.stale_after_seconds%');

    $services->set(MailLogCleanup::class);
    $services->set(QueueWorker::class);
    $services->set(ProcessMailQueueCommand::class);
};
