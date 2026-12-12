<?php

declare(strict_types=1);

namespace Catlyn\DataQualityBundle\EventListener;

use Catlyn\DataQualityBundle\Engine\Evaluation;
use Catlyn\DataQualityBundle\Repository\ProfileRepository;
use Catlyn\DataQualityBundle\Repository\ScoreRepository;
use Catlyn\DataQualityBundle\Service\QualityGate;
use Catlyn\DataQualityBundle\Service\Recalculator;
use Catlyn\Event\DataObjectEvents;
use Catlyn\Event\Model\DataObjectEvent;
use Catlyn\Model\DataObject\Concrete;
use Catlyn\Model\Element\ValidationException;
use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;

/**
 * Keeps scores fresh on save and blocks publishing below the profile threshold.
 */
final class DataObjectListener
{
    public const MODE_SYNC = 'sync';
    public const MODE_ASYNC = 'async';
    public const MODE_OFF = 'off';

    /** @var array<int,Evaluation[]> evaluations from pre-save, reused after save */
    private array $pending = [];

    public function __construct(
        private readonly ProfileRepository $profiles,
        private readonly ScoreRepository $scores,
        private readonly Recalculator $recalculator,
        private readonly QualityGate $gate,
        private readonly string $mode = self::MODE_SYNC,
        private readonly LoggerInterface $logger = new NullLogger(),
    ) {
    }

    #[AsEventListener(event: DataObjectEvents::PRE_ADD)]
    #[AsEventListener(event: DataObjectEvents::PRE_UPDATE)]
    public function onPreSave(DataObjectEvent $event): void
    {
        $object = $event->getObject();
        if (!$object instanceof Concrete || self::isAutoSave($event) || !$this->hasProfiles($object)) {
            return;
        }
        if (!$object->isPublished() || !$this->gate->isEnforcing()) {
            return;
        }

        $evaluations = $this->recalculator->evaluateObject($object);
        $this->pending[spl_object_id($object)] = $evaluations;
        foreach ($evaluations as $evaluation) {
            $reason = $evaluation->publishBlockReason();
            if ($reason !== null) {
                unset($this->pending[spl_object_id($object)]);

                throw new ValidationException($reason);
            }
        }
    }

    #[AsEventListener(event: DataObjectEvents::POST_ADD)]
    #[AsEventListener(event: DataObjectEvents::POST_UPDATE)]
    public function onPostSave(DataObjectEvent $event): void
    {
        $object = $event->getObject();
        if (!$object instanceof Concrete || self::isAutoSave($event)) {
            return;
        }
        $key = spl_object_id($object);
        $pending = $this->pending[$key] ?? null;
        unset($this->pending[$key]);

        if ($this->mode === self::MODE_OFF || !$this->hasProfiles($object)) {
            return;
        }

        try {
            if ($this->mode === self::MODE_ASYNC) {
                $this->recalculator->queueIds([(int) $object->getId()]);

                return;
            }
            if ($pending !== null && $pending !== [] && $pending[0]->objectId === (int) $object->getId()) {
                $this->scores->saveMany($pending);
            } else {
                $this->recalculator->recalculateObject($object);
            }
        } catch (\Throwable $e) {
            // never break a save because scoring failed
            $this->logger->error('Data quality score update failed for object {id}: {error}', ['id' => $object->getId(), 'error' => $e->getMessage(), 'exception' => $e]);
        }
    }

    #[AsEventListener(event: DataObjectEvents::POST_DELETE)]
    public function onPostDelete(DataObjectEvent $event): void
    {
        $object = $event->getObject();
        if ($object instanceof Concrete && $object->getId()) {
            try {
                $this->scores->deleteForObject((int) $object->getId());
            } catch (\Throwable $e) {
                $this->logger->error('Data quality cleanup failed for object {id}: {error}', ['id' => $object->getId(), 'error' => $e->getMessage()]);
            }
        }
    }

    private function hasProfiles(Concrete $object): bool
    {
        try {
            return $this->profiles->findActiveForClass((string) $object->getClassId()) !== [];
        } catch (\Throwable) {
            // tables not installed yet
            return false;
        }
    }

    private static function isAutoSave(DataObjectEvent $event): bool
    {
        return ($event->hasArgument('isAutoSave') && $event->getArgument('isAutoSave'))
            || ($event->hasArgument('saveVersionOnly') && $event->getArgument('saveVersionOnly'));
    }
}
