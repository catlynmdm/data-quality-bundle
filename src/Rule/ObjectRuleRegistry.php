<?php

declare(strict_types=1);

namespace Catlyn\DataQualityBundle\Rule;

use Symfony\Component\DependencyInjection\Attribute\TaggedIterator;

final class ObjectRuleRegistry
{
    /** @var array<string,ObjectRuleInterface> */
    private array $rules = [];

    /** @param iterable<ObjectRuleInterface> $rules */
    public function __construct(#[TaggedIterator('catlyn_dq.object_rule')] iterable $rules = [])
    {
        foreach ($rules as $rule) {
            $this->rules[$rule->getName()] = $rule;
        }
    }

    /** @return array<string,ObjectRuleInterface> */
    public function all(): array
    {
        return $this->rules;
    }

    public function get(string $name): ?ObjectRuleInterface
    {
        return $this->rules[$name] ?? null;
    }
}
