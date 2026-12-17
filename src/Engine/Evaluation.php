<?php

declare(strict_types=1);

namespace Catlyn\DataQualityBundle\Engine;

use Catlyn\DataQualityBundle\I18n\Texts;
use Catlyn\DataQualityBundle\Model\Profile;

final class Evaluation
{
    /**
     * @param RuleResult[]        $results
     * @param array<string,float> $localeScores
     */
    public function __construct(
        public readonly Profile $profile,
        public readonly int $objectId,
        public readonly float $score,
        public readonly float $passedWeight,
        public readonly float $totalWeight,
        public readonly array $localeScores,
        public readonly array $results,
        public readonly int $calculatedAt,
    ) {
    }

    public function failedResults(): array
    {
        return array_values(array_filter($this->results, static fn (RuleResult $r) => $r->counts() && $r->ratio < 1.0));
    }

    public function blockingFailures(): array
    {
        return array_values(array_filter($this->results, static fn (RuleResult $r) => $r->isBlockingFailure()));
    }

    public function errors(): array
    {
        return array_values(array_filter($this->results, static fn (RuleResult $r) => $r->status === RuleResult::ERROR));
    }

    public function passes(): bool
    {
        return $this->score >= $this->profile->passThreshold && $this->blockingFailures() === [];
    }

    /** Null when publishing is allowed, otherwise a plain-language reason. */
    public function publishBlockReason(): ?string
    {
        if (!$this->profile->blockPublish) {
            return null;
        }
        $threshold = $this->profile->publishThreshold ?? $this->profile->passThreshold;
        $reasons = [];
        if ($this->score < $threshold) {
            $reasons[] = Texts::t('the quality score is {score}%, publishing needs at least {threshold}%', ['{score}' => self::pct($this->score), '{threshold}' => self::pct($threshold)]);
        }
        foreach ($this->blockingFailures() as $r) {
            $reasons[] = $r->failures[0]['message'] ?? Texts::t('rule "{rule}" must pass', ['{rule}' => $r->rule->name]);
        }
        if ($reasons === []) {
            return null;
        }

        return Texts::t('This object can\'t be published yet because {reasons}. Fix this and publish again, or save without publishing. (Quality profile "{profile}")', [
            '{reasons}' => implode('; ', array_slice($reasons, 0, 5)), '{profile}' => $this->profile->name,
        ]);
    }

    public function toArray(): array
    {
        return [
            'profileId' => $this->profile->id,
            'profileName' => $this->profile->name,
            'objectId' => $this->objectId,
            'score' => round($this->score, 2),
            'passed' => $this->passes(),
            'passThreshold' => $this->profile->passThreshold,
            'passedWeight' => round($this->passedWeight, 4),
            'totalWeight' => round($this->totalWeight, 4),
            'localeScores' => $this->localeScores ?: new \stdClass(),
            'blockingFailures' => count($this->blockingFailures()),
            'publishBlockReason' => $this->publishBlockReason(),
            'results' => array_map(static fn (RuleResult $r) => $r->toArray(), $this->results),
            'calculatedAt' => $this->calculatedAt,
        ];
    }

    private static function pct(float $v): string
    {
        return rtrim(rtrim(number_format($v, 1, '.', ''), '0'), '.');
    }
}
