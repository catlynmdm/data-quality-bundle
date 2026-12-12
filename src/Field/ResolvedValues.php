<?php

declare(strict_types=1);

namespace Catlyn\DataQualityBundle\Field;

final class ResolvedValues
{
    public function __construct(
        public readonly array $values,
        public readonly bool $multiple = false,
        public readonly bool $applicable = true,
    ) {
    }

    public static function single(mixed $value): self
    {
        return new self([$value]);
    }

    public static function notApplicable(): self
    {
        return new self([], false, false);
    }
}
