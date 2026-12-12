<?php

declare(strict_types=1);

namespace Catlyn\DataQualityBundle\Service;

use Catlyn\DataQualityBundle\Engine\Evaluation;
use Catlyn\DataQualityBundle\Engine\QualityEvaluator;
use Catlyn\DataQualityBundle\Message\RecalculateObjects;
use Catlyn\DataQualityBundle\Model\Profile;
use Catlyn\DataQualityBundle\Repository\ProfileRepository;
use Catlyn\DataQualityBundle\Repository\ScoreRepository;
use Catlyn\Model\DataObject\Concrete;
use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;
use Symfony\Component\Messenger\MessageBusInterface;

class Recalculator
{
    public function __construct(
        private readonly ProfileRepository $profiles,
        private readonly ScoreRepository $scores,
        private readonly QualityEvaluator $evaluator,
        private readonly MessageBusInterface $bus,
        private readonly int $batchSize = 200,
        private readonly LoggerInterface $logger = new NullLogger(),
    ) {
    }

    /** @return Evaluation[] */
    public function evaluateObject(Concrete $object, ?int $profileId = null): array
    {
        $out = [];
        foreach ($this->profiles->findActiveForClass((string) $object->getClassId()) as $profile) {
            if ($profileId === null || $profile->id === $profileId) {
                $out[] = $this->evaluator->evaluate($object, $profile);
            }
        }

        return $out;
    }

    /** @return Evaluation[] */
    public function recalculateObject(Concrete $object, ?int $profileId = null): array
    {
        $evaluations = $this->evaluateObject($object, $profileId);
        $this->scores->saveMany($evaluations);

        return $evaluations;
    }

    /**
     * Synchronous batch run. Returns [processed, failed].
     *
     * @param int[] $ids
     */
    public function recalculateIds(array $ids, ?int $profileId = null): array
    {
        $processed = 0;
        $failed = 0;
        $buffer = [];
        foreach ($ids as $id) {
            try {
                $object = Concrete::getById((int) $id);
                if (!$object instanceof Concrete) {
                    $this->scores->deleteForObject((int) $id);
                    continue;
                }
                array_push($buffer, ...$this->evaluateObject($object, $profileId));
                ++$processed;
            } catch (\Throwable $e) {
                ++$failed;
                $this->logger->error('Data quality: object {id} could not be scored: {error}', ['id' => $id, 'error' => $e->getMessage(), 'exception' => $e]);
            }
            if (count($buffer) >= $this->batchSize) {
                $this->scores->saveMany($buffer);
                $buffer = [];
            }
        }
        $this->scores->saveMany($buffer);
        \Catlyn::collectGarbage();

        return [$processed, $failed];
    }

    /** Queues the whole profile in chunks. Returns the number of queued objects. */
    public function queueProfile(Profile $profile, bool $onlyStale = false, ?int $chunkSize = null): int
    {
        $chunkSize ??= $this->batchSize;
        $after = 0;
        $queued = 0;
        while ($ids = $this->scores->objectIdsForClass($profile->classId, $after, $chunkSize, $onlyStale, $profile->id)) {
            $this->bus->dispatch(new RecalculateObjects($ids, $profile->id));
            $queued += count($ids);
            $after = (int) end($ids);
        }

        return $queued;
    }

    public function queueIds(array $ids, ?int $profileId = null): void
    {
        foreach (array_chunk(array_map('intval', $ids), $this->batchSize) as $chunk) {
            $this->bus->dispatch(new RecalculateObjects($chunk, $profileId));
        }
    }
}
