<?php

declare(strict_types=1);

namespace Catlyn\DataQualityBundle\Rule\Type;

use Catlyn\DataQualityBundle\I18n\Texts;
use Catlyn\DataQualityBundle\Rule\AbstractRuleType;
use Catlyn\DataQualityBundle\Rule\Comparator;
use Catlyn\DataQualityBundle\Rule\OptionField;
use Catlyn\DataQualityBundle\Rule\RuleContext;
use Catlyn\DataQualityBundle\Rule\RuleOutcome;
use Catlyn\DataQualityBundle\Rule\ValueNormalizer;

/**
 * "If <other field> <condition> then <this field> must <condition>".
 */
final class ConditionalRule extends AbstractRuleType
{
    public function getType(): string
    {
        return 'conditional';
    }

    public function getLabel(): string
    {
        return 'Conditional (if … then …)';
    }

    public function getDescription(): string
    {
        return 'Applies only when another field matches, e.g. "if Category is Food, Allergens must be filled".';
    }

    public function getCategory(): string
    {
        return 'Cross-field';
    }

    public function getOptionFields(): array
    {
        return [
            OptionField::make('if_field', 'If field', OptionField::FIELD, true),
            OptionField::make('if_operator', 'Condition', OptionField::SELECT, true)->choices(Comparator::OPERATORS)->default('not_empty'),
            OptionField::make('if_value', 'Value', OptionField::TEXT, true)
                ->help('For "is one of", separate values with commas.')
                ->showIf('if_operator', array_values(array_filter(array_keys(Comparator::OPERATORS), [Comparator::class, 'needsValue']))),
            OptionField::make('then_operator', 'Then this field', OptionField::SELECT, true)->choices(Comparator::OPERATORS)->default('not_empty'),
            OptionField::make('then_value', 'Value', OptionField::TEXT, true)
                ->showIf('then_operator', array_values(array_filter(array_keys(Comparator::OPERATORS), [Comparator::class, 'needsValue']))),
        ];
    }

    public function skipsEmptyValues(): bool
    {
        return false;
    }

    public function evaluate(mixed $value, array $options, RuleContext $context): RuleOutcome
    {
        $ifField = (string) ($options['if_field'] ?? '');
        $ifOp = (string) ($options['if_operator'] ?? 'not_empty');
        if ($ifField === '' || !Comparator::matches($context->getValue($ifField), $ifOp, $options['if_value'] ?? null)) {
            return RuleOutcome::notApplicable();
        }

        $thenOp = (string) ($options['then_operator'] ?? 'not_empty');
        if (Comparator::matches($value, $thenOp, $options['then_value'] ?? null)) {
            return RuleOutcome::pass();
        }

        $expectation = isset(Comparator::OPERATORS[$thenOp]) ? Texts::t(Comparator::OPERATORS[$thenOp]) : $thenOp;
        if (Comparator::needsValue($thenOp)) {
            $expectation .= ' '.(string) ($options['then_value'] ?? '');
        }

        return RuleOutcome::fail($this->message($context, '{field} must be "{expectation}" because {condition}. Current value: {value}.', [
            '{expectation}' => $expectation,
            '{condition}' => trim(sprintf('%s %s %s', $ifField, isset(Comparator::OPERATORS[$ifOp]) ? Texts::t(Comparator::OPERATORS[$ifOp]) : $ifOp, Comparator::needsValue($ifOp) ? (string) ($options['if_value'] ?? '') : '')),
            '{value}' => ValueNormalizer::isEmpty($value) ? Texts::t('empty') : '"'.self::shorten($value).'"',
        ]));
    }
}
