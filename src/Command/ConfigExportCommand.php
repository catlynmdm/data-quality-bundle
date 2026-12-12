<?php

declare(strict_types=1);

namespace Catlyn\DataQualityBundle\Command;

use Catlyn\DataQualityBundle\Service\ConfigTransfer;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;

#[AsCommand(name: 'catlyn:data-quality:export-config', description: 'Export profiles and rules as JSON')]
final class ConfigExportCommand extends Command
{
    public function __construct(private readonly ConfigTransfer $transfer)
    {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->addArgument('file', InputArgument::OPTIONAL, 'Write to this file instead of stdout');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $json = json_encode($this->transfer->export(), JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
        $file = $input->getArgument('file');
        if ($file) {
            file_put_contents($file, $json."\n");
            $output->writeln(sprintf('<info>Wrote %s</info>', $file));
        } else {
            $output->writeln($json);
        }

        return self::SUCCESS;
    }
}
