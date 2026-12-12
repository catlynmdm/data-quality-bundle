<?php

declare(strict_types=1);

namespace Catlyn\DataQualityBundle\Maintenance;

use Catlyn\DataQualityBundle\Repository\ProfileRepository;
use Catlyn\DataQualityBundle\Repository\ScoreRepository;
use Catlyn\Maintenance\TaskInterface;

/**
 * Records one trend point per profile per day and prunes old points.
 */
final class SnapshotTask implements TaskInterface
{
    public function __construct(
        private readonly ProfileRepository $profiles,
        private readonly ScoreRepository $scores,
        private readonly int $retentionDays = 365,
    ) {
    }

    public function execute(): void
    {
        foreach ($this->profiles->findAll() as $profile) {
            if ($profile->active) {
                $this->scores->recordSnapshot((int) $profile->id);
            }
        }
        $this->scores->pruneSnapshots($this->retentionDays);
    }
}
