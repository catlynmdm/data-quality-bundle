<?php

declare(strict_types=1);

namespace Catlyn\DataQualityBundle\Rule;

use Catlyn\DataQualityBundle\I18n\Texts;
use Symfony\Component\DependencyInjection\Attribute\TaggedIterator;

final class RuleTypeRegistry
{
    /** @var array<string,RuleTypeInterface> */
    private array $types = [];

    /** @param iterable<RuleTypeInterface> $types */
    public function __construct(#[TaggedIterator('catlyn_dq.rule_type')] iterable $types = [])
    {
        foreach ($types as $type) {
            $this->types[$type->getType()] = $type;
        }
    }

    public function get(string $type): ?RuleTypeInterface
    {
        return $this->types[$type] ?? null;
    }

    /** @return array<string,RuleTypeInterface> */
    public function all(): array
    {
        return $this->types;
    }

    public function describe(): array
    {
        $out = [];
        foreach ($this->types as $type) {
            $out[] = [
                'type' => $type->getType(),
                'label' => Texts::t($type->getLabel()),
                'description' => Texts::t($type->getDescription()),
                'category' => Texts::t($type->getCategory()),
                'requiresField' => $type->requiresField(),
                'options' => $type->getOptionFields(),
            ];
        }

        return $out;
    }
}
