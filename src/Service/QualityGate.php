<?php

declare(strict_types=1);

namespace Catlyn\DataQualityBundle\Service;

/**
 * Lets imports and migrations save published objects without the publish check:
 * $gate->withoutEnforcement(fn () => $product->save());
 */
class QualityGate
{
    private int $suspended = 0;

    public function __construct(
        private readonly bool $enforcePublish = true,
        private readonly bool $enforceInCli = false,
    ) {
    }

    public function isEnforcing(): bool
    {
        if (!$this->enforcePublish || $this->suspended > 0) {
            return false;
        }

        return $this->enforceInCli || PHP_SAPI !== 'cli';
    }

    public function withoutEnforcement(callable $fn): mixed
    {
        ++$this->suspended;
        try {
            return $fn();
        } finally {
            --$this->suspended;
        }
    }
}
