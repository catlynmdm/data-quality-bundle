<?php

declare(strict_types=1);

namespace Catlyn\DataQualityBundle\Engine;

use Catlyn\DataQualityBundle\Model\Rule;

final class RuleResult
{
    public const PASSED = 'passed';
    public const PARTIAL = 'partial';
    public const FAILED = 'failed';
    public const NOT_APPLICABLE = 'not_applicable';
    public const ERROR = 'error';

    /**
     * @param array<string,float>                                $localeRatios '' = not localized
     * @param list<array{locale: ?string, message: string}>      $failures
     */
    public function __construct(
        public readonly Rule $rule,
        public readonly string $status,
        public readonly float $ratio,
        public readonly array $localeRatios = [],
        public readonly array $failures = [],
    ) {
    }

    public function counts(): bool
    {
        return $this->status !== self::NOT_APPLICABLE && $this->status !== self::ERROR;
    }

    public function isBlockingFailure(): bool
    {
        return $this->rule->blocking && $this->counts() && $this->ratio < 1.0;
    }

    public function toArray(): array
    {
        return [
            'ruleId' => $this->rule->id,
            'name' => $this->rule->name,
            'type' => $this->rule->type,
            'fieldPath' => $this->rule->fieldPath,
            'weight' => $this->rule->weight,
            'blocking' => $this->rule->blocking,
            'status' => $this->status,
            'ratio' => round($this->ratio, 4),
            'localeRatios' => $this->localeRatios ?: new \stdClass(),
            'failures' => $this->failures,
        ];
    }
}
