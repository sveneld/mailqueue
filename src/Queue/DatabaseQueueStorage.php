<?php

declare(strict_types=1);

namespace MailQueue\Queue;

use DateTimeImmutable;
use MailQueue\Contract\DatabaseAdapterInterface;
use MailQueue\Contract\QueueStorageInterface;
use MailQueue\Message\DeliveryResult;
use MailQueue\Message\EmailMessage;
use MailQueue\Routing\TransportUsage;
use MailQueue\Support\Scalars;

class DatabaseQueueStorage implements QueueStorageInterface
{
    public function __construct(
        private readonly DatabaseAdapterInterface $database,
        private readonly QueueTableNames $tables = new QueueTableNames(),
        private readonly bool $allowUnsafeSingleConsumer = false,
    ) {
    }

    public function enqueueMessage(EmailMessage $message): void
    {
        $payload = $message->toQueueRecord();
        $this->database->execute(
            sprintf(
                'INSERT INTO %s (recipient_email, recipient_name, subject, body, type, attachments, priority, status, add_date, claimed_at)
                 VALUES (:recipientEmail, :recipientName, :subject, :body, :type, :attachments, :priority, :status, :addDate, :claimedAt)',
                $this->tables->queueTable
            ),
            [
                'recipientEmail' => $payload['recipient_email'],
                'recipientName' => $payload['recipient_name'],
                'subject' => $payload['subject'],
                'body' => $payload['body'],
                'type' => $payload['type'],
                'attachments' => $payload['attachments'],
                'priority' => $payload['priority'],
                'status' => 'new',
                'addDate' => (new DateTimeImmutable())->format('Y-m-d H:i:s'),
                'claimedAt' => null,
            ]
        );
    }

    public function claimMessagesForDelivery(int $limit, DateTimeImmutable $staleBefore): array
    {
        $claimTime = new DateTimeImmutable();

        $this->database->beginTransaction();

        try {
            $rows = $this->database->fetchAll(
                sprintf(
                    "SELECT autoincrement_id, recipient_email, recipient_name, type, subject, body, attachments, priority, add_date, claimed_at
                     FROM %s
                     WHERE status = 'new' OR (status = 'process' AND claimed_at < :staleBefore)
                     ORDER BY priority DESC, add_date ASC
                     LIMIT %d%s",
                    $this->tables->queueTable,
                    max(1, $limit),
                    $this->selectForUpdateClause()
                ),
                ['staleBefore' => $staleBefore->format('Y-m-d H:i:s')]
            );

            foreach ($rows as $row) {
                $this->database->execute(
                    sprintf(
                        'UPDATE %s SET status = :status, claimed_at = :claimedAt WHERE autoincrement_id = :id',
                        $this->tables->queueTable
                    ),
                    [
                        'status' => 'process',
                        'claimedAt' => $claimTime->format('Y-m-d H:i:s'),
                        'id' => Scalars::int($row['autoincrement_id']),
                    ]
                );

                $row['claimed_at'] = $claimTime->format('Y-m-d H:i:s');
                $claimedRows[] = $row;
            }

            $this->database->commit();
        } catch (\Throwable $exception) {
            $this->database->rollBack();
            throw $exception;
        }

        return array_map(
            static fn (array $row): EmailMessage => EmailMessage::fromQueueRow($row),
            $claimedRows ?? []
        );
    }

    public function requeueMessage(EmailMessage $message): void
    {
        if ($message->queueId === null) {
            throw new \InvalidArgumentException('Can not requeue a message without queueId.');
        }

        $this->database->execute(
            sprintf(
                'UPDATE %s SET status = :status, claimed_at = :claimedAt, attachments = :attachments WHERE autoincrement_id = :id',
                $this->tables->queueTable
            ),
            [
                'status' => 'new',
                'claimedAt' => null,
                'attachments' => $message->toAttachmentsPayload(),
                'id' => $message->queueId,
            ]
        );
    }

    public function archiveProcessedMessage(EmailMessage $message, DeliveryResult $result): void
    {
        if ($message->queueId === null) {
            throw new \InvalidArgumentException('Can not archive a message without queueId.');
        }

        $this->database->beginTransaction();

        try {
            $payload = $message->toQueueRecord();
            $sendLog = json_encode($result->log, JSON_THROW_ON_ERROR);

            $this->database->execute(
                sprintf(
                    'INSERT INTO %s
                        (recipient_email, recipient_name, type, subject, body, attachments, priority, add_date, send_date, send_log, send_type)
                     VALUES
                        (:recipientEmail, :recipientName, :type, :subject, :body, :attachments, :priority, :addDate, :sendDate, :sendLog, :sendType)',
                    $this->tables->logTable
                ),
                [
                    'recipientEmail' => $payload['recipient_email'],
                    'recipientName' => $payload['recipient_name'],
                    'type' => $payload['type'],
                    'subject' => $payload['subject'],
                    'body' => $payload['body'],
                    'attachments' => $payload['attachments'],
                    'priority' => $payload['priority'],
                    'addDate' => $message->addedAt?->format('Y-m-d H:i:s') ?? (new DateTimeImmutable())->format('Y-m-d H:i:s'),
                    'sendDate' => (new DateTimeImmutable())->format('Y-m-d H:i:s'),
                    'sendLog' => $sendLog,
                    'sendType' => $result->transportName,
                ]
            );

            $this->database->execute(
                sprintf('DELETE FROM %s WHERE autoincrement_id = :id', $this->tables->queueTable),
                ['id' => $message->queueId]
            );

            $this->database->commit();
        } catch (\Throwable $exception) {
            $this->database->rollBack();
            throw $exception;
        }
    }

    public function collectTransportUsage(
        string $transportName,
        DateTimeImmutable $hourlySince,
        DateTimeImmutable $dailySince,
        DateTimeImmutable $monthlySince,
    ): TransportUsage {
        $row = $this->database->fetchOne(
            sprintf(
                'SELECT
                    SUM(CASE WHEN send_date >= :hourlySince THEN 1 ELSE 0 END) AS hourly,
                    SUM(CASE WHEN send_date >= :dailySince THEN 1 ELSE 0 END) AS daily,
                    SUM(CASE WHEN send_date >= :monthlySince THEN 1 ELSE 0 END) AS monthly
                 FROM %s
                 WHERE send_type = :transport',
                $this->tables->logTable
            ),
            [
                'transport' => $transportName,
                'hourlySince' => $hourlySince->format('Y-m-d H:i:s'),
                'dailySince' => $dailySince->format('Y-m-d H:i:s'),
                'monthlySince' => $monthlySince->format('Y-m-d H:i:s'),
            ]
        ) ?? [];

        return new TransportUsage(
            hourly: Scalars::int($row['hourly'] ?? 0),
            daily: Scalars::int($row['daily'] ?? 0),
            monthly: Scalars::int($row['monthly'] ?? 0),
        );
    }

    public function deleteArchivedMessagesOlderThan(DateTimeImmutable $before, int $limit): int
    {
        // Підзапит обгорнутий у похідну таблицю (SELECT autoincrement_id
        // FROM (SELECT ... ) AS tmp_...) навмисно: MySQL забороняє
        // модифікувати таблицю й одночасно вибирати з неї напряму в
        // підзапиті одного DELETE/UPDATE (Error 1093 "You can't specify
        // target table for update in FROM clause"). Похідна таблиця
        // матеріалізує результат ДО того, як MySQL бачить конфлікт з
        // таблицею, що редагується, - той самий трюк валідний і на
        // PostgreSQL, і на SQLite, тож жоден інший драйвер від цього не
        // ламається.
        return $this->database->execute(
            sprintf(
                'DELETE FROM %1$s
                 WHERE autoincrement_id IN (
                    SELECT autoincrement_id FROM (
                        SELECT autoincrement_id FROM %1$s WHERE send_date < :before ORDER BY autoincrement_id ASC LIMIT %2$d
                    ) AS tmp_delete_archived_messages
                 )',
                $this->tables->logTable,
                max(1, $limit)
            ),
            ['before' => $before->format('Y-m-d H:i:s')]
        );
    }

    public function clearArchivedSendLogsOlderThan(DateTimeImmutable $before, int $limit): int
    {
        // Той самий обхід MySQL Error 1093, що й у deleteArchivedMessagesOlderThan() -
        // дивись коментар там.
        return $this->database->execute(
            sprintf(
                "UPDATE %1\$s SET send_log = ''
                 WHERE autoincrement_id IN (
                    SELECT autoincrement_id FROM (
                        SELECT autoincrement_id FROM %1\$s WHERE send_date < :before AND send_log <> '' ORDER BY autoincrement_id ASC LIMIT %2\$d
                    ) AS tmp_clear_archived_send_logs
                 )",
                $this->tables->logTable,
                max(1, $limit)
            ),
            ['before' => $before->format('Y-m-d H:i:s')]
        );
    }

    private function selectForUpdateClause(): string
    {
        return match ($this->database->driverName()) {
            'mysql', 'pgsql' => ' FOR UPDATE SKIP LOCKED',
            default => $this->allowUnsafeSingleConsumer ? '' : throw new \RuntimeException(
                sprintf(
                    'Driver "%s" does not support FOR UPDATE SKIP LOCKED. Provide a custom queue storage or explicitly allow single-consumer mode.',
                    $this->database->driverName()
                )
            ),
        };
    }
}
