<?php

declare(strict_types=1);

namespace MailQueue\Contract;

interface DatabaseAdapterInterface
{
    public function driverName(): string;

    /**
     * @param array<string, mixed> $params
     * @return list<array<string, mixed>>
     */
    public function fetchAll(string $sql, array $params = []): array;

    /**
     * @param array<string, mixed> $params
     * @return array<string, mixed>|null
     */
    public function fetchOne(string $sql, array $params = []): ?array;

    /**
     * @param array<string, mixed> $params
     */
    public function fetchValue(string $sql, array $params = []): mixed;

    /**
     * @param array<string, mixed> $params
     */
    public function execute(string $sql, array $params = []): int;

    public function beginTransaction(): void;

    public function commit(): void;

    public function rollBack(): void;
}
