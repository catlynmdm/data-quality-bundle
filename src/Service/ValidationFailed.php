<?php

declare(strict_types=1);

namespace Catlyn\DataQualityBundle\Service;

final class ValidationFailed extends \RuntimeException
{
    /** @param array<string,string> $errors field => plain-language message */
    public function __construct(public readonly array $errors)
    {
        parent::__construct('Please fix the highlighted fields.');
    }
}
