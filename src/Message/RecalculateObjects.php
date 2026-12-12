<?php

declare(strict_types=1);

namespace Catlyn\DataQualityBundle\Message;

final class RecalculateObjects
{
    /** @param int[] $objectIds */
    public function __construct(
        public readonly array $objectIds,
        public readonly ?int $profileId = null,
    ) {
    }
}
