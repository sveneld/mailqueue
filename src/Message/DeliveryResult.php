<?php

declare(strict_types=1);

namespace MailQueue\Message;

readonly class DeliveryResult
{
    /**
     * @param list<string> $log
     * @param array<string, mixed> $meta
     */
    public function __construct(
        public string $transportName,
        public bool $successful,
        public array $log,
        public array $meta = [],
    ) {
    }

    /**
     * @param list<string> $log
     * @param array<string, mixed> $meta
     */
    public static function success(string $transportName, array $log = [], array $meta = []): self
    {
        return new self($transportName, true, $log, $meta);
    }

    /**
     * @param list<string> $log
     * @param array<string, mixed> $meta
     */
    public static function failure(string $transportName, array $log = [], array $meta = []): self
    {
        return new self($transportName, false, $log, $meta);
    }
}
