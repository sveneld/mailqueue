<?php

declare(strict_types=1);

namespace MailQueue\Adapters\Yii\Console;

use MailQueue\Processing\QueueWorker;
use yii\console\Controller;
use yii\console\ExitCode;

class ProcessMailQueueController extends Controller
{
    public QueueWorker|string|array|null $worker = null;

    public function init(): void
    {
        parent::init();
        $this->worker = \yii\di\Instance::ensure($this->worker, QueueWorker::class);
    }

    public function actionIndex(int $limit = 5): int
    {
        if ($limit < 1) {
            $this->stderr("The limit must be greater than zero.\n");

            return ExitCode::DATAERR;
        }

        $report = $this->worker->run($limit);

        $this->stdout(sprintf(
            "Processed: %d, sent: %d, deferred: %d, logs cleared: %d, logs deleted: %d\n",
            $report->processing->processed(),
            $report->processing->sent(),
            $report->processing->released(),
            $report->cleanup->clearedSendLogs,
            $report->cleanup->deletedArchivedMessages
        ));

        return ExitCode::OK;
    }
}
