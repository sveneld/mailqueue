<?php

declare(strict_types=1);

namespace MailQueue\Processing;

use MailQueue\Contract\MailTransportInterface;
use MailQueue\Contract\QueueStorageInterface;
use MailQueue\Contract\TransportResolverInterface;
use MailQueue\Message\DeliveryResult;
use MailQueue\Message\EmailMessage;
use Psr\Log\LoggerInterface;

class QueueProcessor
{
    /**
     * @param array<string, MailTransportInterface> $transports
     */
    public function __construct(
        private readonly QueueStorageInterface $storage,
        private readonly TransportResolverInterface $resolver,
        private readonly array $transports,
        private readonly LoggerInterface $logger,
        private readonly ?string $fallbackTransport = null,
        private readonly int $staleAfterSeconds = 600,
    ) {
    }

    public function process(int $limit = 5): ProcessingReport
    {
        $report = new ProcessingReport();
        $staleBefore = new \DateTimeImmutable(sprintf('-%d seconds', $this->staleAfterSeconds));
        $messages = $this->storage->claimMessagesForDelivery($limit, $staleBefore);

        foreach ($messages as $message) {
            $report->incrementProcessed();

            if ($message->queueId === null) {
                $this->logger->warning('Skipping queue row without identifier.');
                $report->incrementReleased();
                continue;
            }

            if ($this->deliver($message)) {
                $report->incrementSent();
                continue;
            }

            $this->storage->requeueMessage($message);
            $report->incrementReleased();
        }

        return $report;
    }

    private function deliver(EmailMessage $message): bool
    {
        $transportNames = $this->resolver->resolveCandidates($message);
        if ($this->fallbackTransport !== null && !in_array($this->fallbackTransport, $transportNames, true)) {
            $transportNames[] = $this->fallbackTransport;
        }

        if ($transportNames === []) {
            $this->logger->warning('No mail transport matched message.', [
                'queueId' => $message->queueId,
                'recipient' => $message->recipient->email,
                'type' => $message->type,
            ]);

            return false;
        }

        foreach ($transportNames as $transportName) {
            $transport = $this->transports[$transportName] ?? null;
            if ($transport === null) {
                $this->logger->warning('Configured mail transport is missing.', [
                    'queueId' => $message->queueId,
                    'transport' => $transportName,
                ]);
                continue;
            }

            $result = $this->sendWithTransport($transport, $message);
            if ($result->successful) {
                $this->storage->archiveProcessedMessage($message, $result);

                return true;
            }
        }

        return false;
    }

    private function sendWithTransport(MailTransportInterface $transport, EmailMessage $message): DeliveryResult
    {
        try {
            $result = $transport->send($message);
        } catch (\Throwable $exception) {
            $this->logger->error('Mail transport threw an exception.', [
                'queueId' => $message->queueId,
                'transport' => $transport->name(),
                'exception' => $exception,
            ]);

            return DeliveryResult::failure($transport->name(), [$exception->getMessage()]);
        }

        if (!$result->successful) {
            $this->logger->warning('Mail transport rejected message.', [
                'queueId' => $message->queueId,
                'transport' => $transport->name(),
                'recipient' => $message->recipient->email,
                'log' => $result->log,
            ]);
        }

        return $result;
    }
}
