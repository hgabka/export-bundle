<?php

namespace Hgabka\ExportBundle\Command;

use Hgabka\ExportBundle\Publish\Publisher;
use Hgabka\UtilsBundle\Attribute\AsCronJob;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Exception\InvalidArgumentException;
use Symfony\Component\Console\Exception\LogicException;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

#[AsCommand(name: 'hgabka:export:publish', description: 'Makes the published export files again')]
#[AsCronJob(schedule: '@daily', description: 'hg_export.cron.publish', title: 'hg_export.cron.publish_title')]
class PublishCommand extends Command
{
    /**
     * @throws LogicException
     */
    public function __construct(private readonly Publisher $publisher)
    {
        parent::__construct();
    }

    /**
     * @throws InvalidArgumentException
     */
    protected function configure(): void
    {
        $this
            ->addArgument('codes', InputArgument::IS_ARRAY, 'Codes of the exports; empty: all of them')
            ->addOption('force', 'f', InputOption::VALUE_NONE, 'Replace the files however few rows they have')
        ;
    }

    /**
     * @throws InvalidArgumentException
     */
    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        /** @var list<string> $codes */
        $codes = $input->getArgument('codes');

        $status = self::SUCCESS;
        $results = $input->getOption('force') ? $this->publisher->forceAll(...$codes) : $this->publisher->publishAll(...$codes);
        foreach ($results as $result) {
            if (null !== $result->error) {
                $io->writeln(sprintf('<error>%s: %s</error>', $result->code, $result->error->getMessage()));
                $status = self::FAILURE;
            } elseif (!$result->active) {
                $io->writeln(sprintf('%s: switched off', $result->code));
            } else {
                $io->writeln(sprintf('<info>%s</info>: %d rows', $result->code, $result->rows));
            }
        }

        return $status;
    }
}
