<?php

namespace Hgabka\ExportBundle\Command;

use Hgabka\ExportBundle\Background\BackgroundRunner;
use Hgabka\ExportBundle\Background\Job;
use Hgabka\UtilsBundle\Attribute\AsCronJob;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Exception\LogicException;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Throwable;

/**
 * Registered only in a project with a background export.
 */
#[AsCommand(name: 'hgabka:export:run-queued', description: 'Makes the exports that wait for the background')]
#[AsCronJob(schedule: '* * * * *', description: 'hg_export.cron.queued', title: 'hg_export.cron.queued_title')]
class RunQueuedCommand extends Command
{
    /**
     * @throws LogicException
     */
    public function __construct(private readonly BackgroundRunner $runner)
    {
        parent::__construct();
    }

    /**
     * @throws Throwable
     */
    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $status = self::SUCCESS;
        foreach ($this->runner->run() as $job) {
            if (Job::DONE === $job->status) {
                $output->writeln(sprintf('<info>%s</info>: %d rows', $job->code, $job->rows));
            } else {
                $output->writeln(sprintf('<error>%s: failed, see the log</error>', $job->code));
                $status = self::FAILURE;
            }
        }

        return $status;
    }
}
