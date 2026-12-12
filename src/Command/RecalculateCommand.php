<?php

declare(strict_types=1);

namespace Catlyn\DataQualityBundle\Command;

use Catlyn\DataQualityBundle\Model\Profile;
use Catlyn\DataQualityBundle\Repository\ProfileRepository;
use Catlyn\DataQualityBundle\Repository\ScoreRepository;
use Catlyn\DataQualityBundle\Service\Recalculator;
use Catlyn\Model\DataObject\ClassDefinition;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

#[AsCommand(name: 'catlyn:data-quality:recalculate', description: 'Recalculate data quality scores')]
final class RecalculateCommand extends Command
{
    public function __construct(
        private readonly ProfileRepository $profiles,
        private readonly ScoreRepository $scores,
        private readonly Recalculator $recalculator,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            // not "--profile": the console application already owns that option
            ->addOption('profile-id', 'p', InputOption::VALUE_REQUIRED | InputOption::VALUE_IS_ARRAY, 'Profile ID(s). Default: all active profiles')
            ->addOption('class', 'c', InputOption::VALUE_REQUIRED, 'Only profiles of this class (ID or name)')
            ->addOption('object', 'o', InputOption::VALUE_REQUIRED | InputOption::VALUE_IS_ARRAY, 'Only these object IDs')
            ->addOption('only-stale', null, InputOption::VALUE_NONE, 'Only objects without a score or with a stale score')
            ->addOption('async', null, InputOption::VALUE_NONE, 'Queue the work for messenger:consume catlyn_data_quality instead of running it here')
            ->addOption('batch-size', null, InputOption::VALUE_REQUIRED, 'Objects per batch', '200')
            ->setHelp(<<<'HELP'
Examples:
  <info>bin/console catlyn:data-quality:recalculate</info>                       all profiles, in this process
  <info>bin/console catlyn:data-quality:recalculate --class=Product --async</info> queue it for the worker
  <info>bin/console catlyn:data-quality:recalculate --only-stale</info>            after editing rules
  <info>bin/console catlyn:data-quality:recalculate -o 123 -o 456</info>          single objects
HELP);
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $batch = max(1, (int) $input->getOption('batch-size'));
        $profiles = $this->selectProfiles($input, $io);
        if ($profiles === null) {
            return self::FAILURE;
        }
        if ($profiles === []) {
            $io->warning('No active profiles found. Create one in Data Quality first.');

            return self::SUCCESS;
        }

        $objectIds = array_map('intval', (array) $input->getOption('object'));
        if ($objectIds) {
            if ($input->getOption('async')) {
                $this->recalculator->queueIds($objectIds);
                $io->success(sprintf('Queued %d objects.', count($objectIds)));
            } else {
                [$done, $failed] = $this->recalculator->recalculateIds($objectIds);
                $io->success(sprintf('Scored %d objects (%d failed).', $done, $failed));
            }

            return self::SUCCESS;
        }

        $onlyStale = (bool) $input->getOption('only-stale');
        foreach ($profiles as $profile) {
            $io->section(sprintf('%s (#%d, class %s)', $profile->name, $profile->id, $profile->classId));
            if ($input->getOption('async')) {
                $queued = $this->recalculator->queueProfile($profile, $onlyStale, $batch);
                $io->writeln(sprintf('Queued %d objects. Run <info>bin/console messenger:consume catlyn_data_quality</info> to process them.', $queued));
                continue;
            }

            $total = $onlyStale
                ? $this->scores->countUnscored((int) $profile->id, $profile->classId) + $this->scores->summary((int) $profile->id, $profile->classId, $profile->passThreshold)['stale']
                : $this->scores->countObjectsForClass($profile->classId);
            $bar = $io->createProgressBar($total);
            $bar->setFormat(' %current%/%max% [%bar%] %percent:3s%% %elapsed:6s%/%estimated:-6s% %memory:6s%');
            $after = 0;
            $doneAll = 0;
            $failedAll = 0;
            while ($ids = $this->scores->objectIdsForClass($profile->classId, $after, $batch, $onlyStale, $profile->id)) {
                [$done, $failed] = $this->recalculator->recalculateIds($ids, $profile->id);
                $doneAll += $done;
                $failedAll += $failed;
                $after = (int) end($ids);
                $bar->advance(count($ids));
            }
            $bar->finish();
            $this->scores->recordSnapshot((int) $profile->id);
            $io->newLine(2);
            $io->writeln(sprintf('Scored %d objects%s.', $doneAll, $failedAll ? sprintf(', <error>%d failed (see the log)</error>', $failedAll) : ''));
        }

        $io->success('Done.');

        return self::SUCCESS;
    }

    /** @return Profile[]|null */
    private function selectProfiles(InputInterface $input, SymfonyStyle $io): ?array
    {
        $ids = array_map('intval', (array) $input->getOption('profile-id'));
        $classOpt = (string) $input->getOption('class');
        $classId = null;
        if ($classOpt !== '') {
            $class = ClassDefinition::getById($classOpt) ?? ClassDefinition::getByName($classOpt);
            if (!$class) {
                $io->error(sprintf('Class "%s" was not found.', $classOpt));

                return null;
            }
            $classId = (string) $class->getId();
        }

        return array_values(array_filter($this->profiles->findAll(), static fn (Profile $p) => $p->active
            && ($ids === [] || in_array($p->id, $ids, true))
            && ($classId === null || $p->classId === $classId)));
    }
}
