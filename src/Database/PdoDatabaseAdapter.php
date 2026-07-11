<?php

declare(strict_types=1);

namespace MailQueue\Database;

use MailQueue\Contract\DatabaseAdapterInterface;
use PDO;
use PDOStatement;

class PdoDatabaseAdapter implements DatabaseAdapterInterface
{
    public function __construct(private readonly PDO $pdo)
    {
        $this->pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $this->pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
    }

    public function driverName(): string
    {
        return (string) $this->pdo->getAttribute(PDO::ATTR_DRIVER_NAME);
    }

    public function fetchAll(string $sql, array $params = []): array
    {
        return array_values($this->prepareAndExecute($sql, $params)->fetchAll() ?: []);
    }

    public function fetchOne(string $sql, array $params = []): ?array
    {
        $result = $this->prepareAndExecute($sql, $params)->fetch();

        return $result === false ? null : $result;
    }

    public function fetchValue(string $sql, array $params = []): mixed
    {
        $value = $this->prepareAndExecute($sql, $params)->fetchColumn();

        return $value === false ? null : $value;
    }

    public function execute(string $sql, array $params = []): int
    {
        return $this->prepareAndExecute($sql, $params)->rowCount();
    }

    public function beginTransaction(): void
    {
        if (!$this->pdo->inTransaction()) {
            $this->pdo->beginTransaction();
        }
    }

    public function commit(): void
    {
        if ($this->pdo->inTransaction()) {
            $this->pdo->commit();
        }
    }

    public function rollBack(): void
    {
        if ($this->pdo->inTransaction()) {
            $this->pdo->rollBack();
        }
    }

    /**
     * @param array<string, mixed> $params
     */
    private function prepareAndExecute(string $sql, array $params): PDOStatement
    {
        $statement = $this->pdo->prepare($sql);
        $statement->execute($params);

        return $statement;
    }
}
