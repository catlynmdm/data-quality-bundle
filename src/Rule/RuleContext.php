<?php

declare(strict_types=1);

namespace Catlyn\DataQualityBundle\Rule;

use Catlyn\DataQualityBundle\Field\FieldValueResolver;
use Catlyn\DataQualityBundle\Model\Profile;
use Catlyn\DataQualityBundle\Model\Rule;
use Catlyn\Model\DataObject\Concrete;

final class RuleContext
{
    public function __construct(
        public readonly Concrete $object,
        public readonly Rule $rule,
        public readonly Profile $profile,
        public readonly ?string $locale,
        public readonly string $fieldLabel,
        private readonly FieldValueResolver $resolver,
    ) {
    }

    /** Read another field of the same object, e.g. for cross-field rules. */
    public function getValue(string $fieldPath, ?string $locale = null): mixed
    {
        $values = $this->resolver->resolve($this->object, $fieldPath, $locale ?? $this->locale);

        return $values->multiple ? $values->values : ($values->values[0] ?? null);
    }

    public function label(): string
    {
        return $this->locale ? sprintf('%s (%s)', $this->fieldLabel, $this->locale) : $this->fieldLabel;
    }
}
