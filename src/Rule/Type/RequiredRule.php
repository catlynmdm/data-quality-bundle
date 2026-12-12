<?php

declare(strict_types=1);

namespace Catlyn\DataQualityBundle\Rule\Type;

use Catlyn\DataQualityBundle\Rule\AbstractRuleType;
use Catlyn\DataQualityBundle\Rule\OptionField;
use Catlyn\DataQualityBundle\Rule\RuleContext;
use Catlyn\DataQualityBundle\Rule\RuleOutcome;
use Catlyn\DataQualityBundle\Rule\ValueNormalizer;

final class RequiredRule extends AbstractRuleType
{
    public function getType(): string
    {
        return 'required';
    }

    public function getLabel(): string
    {
        return 'Required (completeness)';
    }

    public function getDescription(): string
    {
        return 'The field must have a value. Works for text, numbers, selects, relations, images and lists.';
    }

    public function getCategory(): string
    {
        return 'Completeness';
    }

    public function getOptionFields(): array
    {
        return [
            OptionField::make('min_items', 'Minimum number of items', OptionField::INTEGER)
                ->help('For lists, relations and galleries. Leave empty for "at least one".')
                ->advanced(),
        ];
    }

    public function skipsEmptyValues(): bool
    {
        return false;
    }

    public function evaluate(mixed $value, array $options, RuleContext $context): RuleOutcome
    {
        if (ValueNormalizer::isEmpty($value)) {
            return RuleOutcome::fail($this->message($context, '{field} is empty. Add a value.'));
        }

        $min = (int) ($options['min_items'] ?? 0);
        if ($min > 1) {
            $count = count(array_filter(ValueNormalizer::items($value), static fn ($i) => !ValueNormalizer::isEmpty($i)));
            if ($count < $min) {
                return RuleOutcome::partial($count / $min, $this->message($context, '{field} has {count} of {min} required items. Add {missing} more.', [
                    '{count}' => $count, '{min}' => $min, '{missing}' => $min - $count,
                ]));
            }
        }

        return RuleOutcome::pass();
    }
}
