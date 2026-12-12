<?php

declare(strict_types=1);

namespace Catlyn\DataQualityBundle\MessageHandler;

use Catlyn\DataQualityBundle\Message\RecalculateObjects;
use Catlyn\DataQualityBundle\Service\Recalculator;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;

#[AsMessageHandler]
final class RecalculateObjectsHandler
{
    public function __construct(private readonly Recalculator $recalculator)
    {
    }

    public function __invoke(RecalculateObjects $message): void
    {
        $this->recalculator->recalculateIds($message->objectIds, $message->profileId);
    }
}
