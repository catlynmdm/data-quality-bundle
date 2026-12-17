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

final class CompareFieldsRule extends AbstractRuleType
{
    private const OPS = [
        'lt' => 'less than', 'lte' => 'less than or equal to', 'gt' => 'greater than',
        'gte' => 'greater than or equal to', 'equals' => 'equal to', 'not_equals' => 'different from',
    ];

    public function getType(): string
    {
        return 'compare_fields';
    }

    public function getLabel(): string
    {
        return 'Compare with another field';
    }

    public function getDescription(): string
    {
        return 'Compares two fields, e.g. sale price ≤ list price, or valid-from ≤ valid-to.';
    }

    public function getCategory(): string
    {
        return 'Cross-field';
    }

    public function getOptionFields(): array
    {
        return [
            OptionField::make('operator', 'This field must be', OptionField::SELECT, true)->choices(self::OPS)->default('lte'),
            OptionField::make('other_field', 'Other field', OptionField::FIELD, true),
        ];
    }

    public function evaluate(mixed $value, array $options, RuleContext $context): RuleOutcome
    {
        $otherPath = (string) ($options['other_field'] ?? '');
        $other = $context->getValue($otherPath);
        if (ValueNormalizer::isEmpty($other)) {
            return RuleOutcome::notApplicable();
        }
        $op = (string) ($options['operator'] ?? 'lte');
        if (in_array($op, ['equals', 'not_equals'], true)) {
            $ok = Comparator::matches($value, $op, ValueNormalizer::scalar($other));
        } else {
            $cmp = Comparator::compare($value, $other);
            if ($cmp === null) {
                return RuleOutcome::fail($this->message($context, '{field} cannot be compared with {other}. Both must be numbers or dates.', ['{other}' => $otherPath]));
            }
            $ok = Comparator::matches($value, $op, ValueNormalizer::scalar($other));
        }

        return $ok ? RuleOutcome::pass() : RuleOutcome::fail($this->message($context, '{field} ({value}) must be {op} {other} ({otherValue}).', [
            '{value}' => self::shorten($value), '{op}' => isset(self::OPS[$op]) ? Texts::t(self::OPS[$op]) : $op,
            '{other}' => $otherPath, '{otherValue}' => self::shorten($other),
        ]));
    }
}
