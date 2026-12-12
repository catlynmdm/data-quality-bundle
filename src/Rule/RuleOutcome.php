<?php

declare(strict_types=1);

namespace Catlyn\DataQualityBundle\Rule;

/**
 * Result of one rule check. Ratio allows partial credit (e.g. 3 of 5 images present).
 */
final class RuleOutcome
{
    private function __construct(
        public readonly float $ratio,
        public readonly ?string $message = null,
        public readonly bool $applicable = true,
    ) {
    }

    public static function pass(): self
    {
        return new self(1.0);
    }

    public static function fail(string $message): self
    {
        return new self(0.0, $message);
    }

    public static function partial(float $ratio, string $message): self
    {
        $ratio = max(0.0, min(1.0, $ratio));

        return $ratio >= 1.0 ? self::pass() : new self($ratio, $message);
    }

    /** Rule does not apply here (e.g. empty value on an optional field); counts as passed. */
    public static function notApplicable(): self
    {
        return new self(1.0, null, false);
    }

    public function passed(): bool
    {
        return $this->ratio >= 1.0;
    }
}
