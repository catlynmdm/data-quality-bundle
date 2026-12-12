<?php

declare(strict_types=1);

namespace Catlyn\DataQualityBundle\Rule;

use Symfony\Component\DependencyInjection\Attribute\AutoconfigureTag;

/**
 * Object-level check for project logic (ERP lookups, cross-object checks, ...).
 * Selected in the UI through the "Custom service" rule type.
 */
#[AutoconfigureTag('catlyn_dq.object_rule')]
interface ObjectRuleInterface
{
    public function getName(): string;

    public function getLabel(): string;

    /** @return OptionField[] */
    public function getOptionFields(): array;

    /** Class IDs this check is meant for, or null for all classes. */
    public function getSupportedClassIds(): ?array;

    public function check(RuleContext $context, array $options): RuleOutcome;
}
