<?php

declare(strict_types=1);

namespace Catlyn\DataQualityBundle\Command;

use Catlyn\DataQualityBundle\Model\Json;
use Catlyn\DataQualityBundle\Service\ConfigTransfer;
use Catlyn\DataQualityBundle\Service\ValidationFailed;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

#[AsCommand(name: 'catlyn:data-quality:import-config', description: 'Import profiles and rules from a JSON export')]
final class ConfigImportCommand extends Command
{
    public function __construct(private readonly ConfigTransfer $transfer)
    {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->addArgument('file', InputArgument::REQUIRED, 'JSON file from catlyn:data-quality:export-config')
            ->setHelp('Profiles with the same class and name are replaced; others are created. Scores are marked stale.');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $file = (string) $input->getArgument('file');
        if (!is_readable($file)) {
            $io->error(sprintf('Cannot read %s.', $file));

            return self::FAILURE;
        }
        try {
            $result = $this->transfer->import(Json::decodeMap((string) file_get_contents($file)));
        } catch (ValidationFailed $e) {
            $io->error(array_values($e->errors));

            return self::FAILURE;
        }
        $io->success(sprintf('Imported: %d created, %d updated. Run catlyn:data-quality:recalculate --only-stale next.', $result['created'], $result['updated']));

        return self::SUCCESS;
    }
}
