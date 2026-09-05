<?php

declare(strict_types=1);

namespace MailQueue\Routing;

use DateTimeImmutable;
use MailQueue\Contract\QueueStorageInterface;
use MailQueue\Message\EmailMessage;
use MailQueue\Support\Scalars;

readonly class TransportRoute
{
    /**
     * @param list<string> $recipientDomains
     * @param list<string> $messageTypes
     */
    public function __construct(
        public string $transportName,
        public int $priority,
        public array $recipientDomains = [],
        public array $messageTypes = [],
        public int $hourlyLimit = 0,
        public int $dailyLimit = 0,
        public int $monthlyLimit = 0,
    ) {
    }

    /**
     * @param array<string, mixed> $config
     */
    public static function fromConfig(array $config): self
    {
        return new self(
            transportName: Scalars::string($config['transport'] ?? $config['transport_name'] ?? null),
            priority: Scalars::int($config['priority'] ?? 100),
            recipientDomains: array_values(array_map(
                Scalars::string(...),
                Scalars::array($config['domains'] ?? $config['recipient_domains'] ?? [])
            )),
            messageTypes: array_values(array_map(Scalars::string(...), Scalars::array($config['message_types'] ?? []))),
            hourlyLimit: Scalars::int($config['hourly_limit'] ?? 0),
            dailyLimit: Scalars::int($config['daily_limit'] ?? 0),
            monthlyLimit: Scalars::int($config['monthly_limit'] ?? 0),
        );
    }

    public function matchesMessage(EmailMessage $message): bool
    {
        if ($this->messageTypes !== [] && !in_array($message->type, $this->messageTypes, true)) {
            return false;
        }

        if ($this->recipientDomains === []) {
            return true;
        }

        $recipientParts = explode('@', $message->recipient->email);
        $recipientDomain = strtolower($recipientParts[1] ?? '');

        return in_array($recipientDomain, array_map('strtolower', $this->recipientDomains), true);
    }

    /**
     * @return array{0: int, 1: int, 2: int, 3: string}
     */
    public function sortWeightFor(EmailMessage $message): array
    {
        $domainSpecificity = $this->recipientDomains === [] ? 1 : 0;
        $typeSpecificity = $this->messageTypes === [] ? 1 : 0;

        $recipientParts = explode('@', $message->recipient->email);
        $recipientDomain = strtolower($recipientParts[1] ?? '');
        $exactDomainIndex = array_search($recipientDomain, array_map('strtolower', $this->recipientDomains), true);

        return [
            $exactDomainIndex === false ? $domainSpecificity : 0,
            $typeSpecificity,
            $this->priority,
            $this->transportName,
        ];
    }

    public function isExhausted(QueueStorageInterface $storage, DateTimeImmutable $now): bool
    {
        $usage = $storage->collectTransportUsage(
            $this->transportName,
            $now->sub(new \DateInterval('PT1H')),
            $now->sub(new \DateInterval('P1D')),
            $now->sub(new \DateInterval('P30D'))
        );

        return ($this->hourlyLimit > 0 && $usage->hourly >= $this->hourlyLimit)
            || ($this->dailyLimit > 0 && $usage->daily >= $this->dailyLimit)
            || ($this->monthlyLimit > 0 && $usage->monthly >= $this->monthlyLimit);
    }
}
