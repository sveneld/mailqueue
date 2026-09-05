<?php

declare(strict_types=1);

namespace MailQueue\Adapters\Symfony\Command;

use MailQueue\Processing\QueueWorker;
use MailQueue\Support\Scalars;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;

#[AsCommand(name: 'mailqueue:process', description: 'Process queued mail messages')]
class ProcessMailQueueCommand extends Command
{
    public function __construct(private readonly QueueWorker $worker)
    {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->addOption(
            'limit',
            'l',
            InputOption::VALUE_REQUIRED,
            'Maximum number of queued messages to process.',
            '5'
        );
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $limit = Scalars::int($input->getOption('limit'));
        if ($limit < 1) {
            $output->writeln('<error>The --limit option must be greater than zero.</error>');

            return Command::INVALID;
        }

        $report = $this->worker->run($limit);

        $output->writeln(sprintf(
            'Processed: %d, sent: %d, deferred: %d, logs cleared: %d, logs deleted: %d',
            $report->processing->processed(),
            $report->processing->sent(),
            $report->processing->released(),
            $report->cleanup->clearedSendLogs,
            $report->cleanup->deletedArchivedMessages
        ));

        return Command::SUCCESS;
    }
}
