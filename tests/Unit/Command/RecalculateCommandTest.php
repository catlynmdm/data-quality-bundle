<?php

declare(strict_types=1);

namespace Catlyn\DataQualityBundle\Tests\Unit\Command;

use Catlyn\DataQualityBundle\Command\RecalculateCommand;
use Catlyn\DataQualityBundle\Repository\ProfileRepository;
use Catlyn\DataQualityBundle\Repository\ScoreRepository;
use Catlyn\DataQualityBundle\Service\Recalculator;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Console\Application;
use Symfony\Component\Console\Input\InputOption;

final class RecalculateCommandTest extends TestCase
{
    public function testOptionsDoNotClashWithTheFrameworkConsole(): void
    {
        // the framework's console application defines a global --profile option
        $application = new Application();
        $application->getDefinition()->addOption(new InputOption('--profile', null, InputOption::VALUE_NONE));

        $command = new RecalculateCommand(
            $this->createStub(ProfileRepository::class),
            $this->createStub(ScoreRepository::class),
            $this->createStub(Recalculator::class),
        );
        $command->setApplication($application);
        $command->mergeApplicationDefinition();

        self::assertTrue($command->getDefinition()->hasOption('profile-id'));
        self::assertSame('profile-id', $command->getDefinition()->getOptionForShortcut('p')->getName());
    }
}
