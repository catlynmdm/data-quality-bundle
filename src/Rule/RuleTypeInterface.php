<?php

declare(strict_types=1);

namespace Catlyn\DataQualityBundle\Rule;

use Symfony\Component\DependencyInjection\Attribute\AutoconfigureTag;

/**
 * Value-level rule type. Every service implementing this shows up as a rule type in the UI.
 */
#[AutoconfigureTag('catlyn_dq.rule_type')]
interface RuleTypeInterface
{
    public function getType(): string;

    public function getLabel(): string;

    public function getDescription(): string;

    /** Group shown in the type picker, e.g. "Completeness", "Format". */
    public function getCategory(): string;

    /** @return OptionField[] */
    public function getOptionFields(): array;

    /** @return array<string,string> option name => plain-language error */
    public function validateOptions(array $options): array;

    /** Return false to receive empty values too (required, conditional rules). */
    public function skipsEmptyValues(): bool;

    /** Whether the rule needs a field. Object-level rules may run without one. */
    public function requiresField(): bool;

    public function evaluate(mixed $value, array $options, RuleContext $context): RuleOutcome;
}
