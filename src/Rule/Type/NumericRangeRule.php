<?php

declare(strict_types=1);

namespace Catlyn\DataQualityBundle\Rule\Type;

use Catlyn\DataQualityBundle\I18n\Texts;
use Catlyn\DataQualityBundle\Rule\AbstractRuleType;
use Catlyn\DataQualityBundle\Rule\OptionField;
use Catlyn\DataQualityBundle\Rule\RuleContext;
use Catlyn\DataQualityBundle\Rule\RuleOutcome;
use Catlyn\DataQualityBundle\Rule\ValueNormalizer;

final class NumericRangeRule extends AbstractRuleType
{
    public function getType(): string
    {
        return 'numeric_range';
    }

    public function getLabel(): string
    {
        return 'Number range';
    }

    public function getDescription(): string
    {
        return 'The number must be within a minimum and maximum. Works with numeric, quantity value and text fields.';
    }

    public function getCategory(): string
    {
        return 'Values';
    }

    public function getOptionFields(): array
    {
        return [
            OptionField::make('min', 'Minimum', OptionField::NUMBER),
            OptionField::make('max', 'Maximum', OptionField::NUMBER),
            OptionField::make('exclusive', 'Exclude the limits themselves', OptionField::BOOLEAN)
                ->help('When on, a minimum of 0 means the value must be greater than 0.')->default(false)->advanced(),
            OptionField::make('integer_only', 'Whole numbers only', OptionField::BOOLEAN)->default(false)->advanced(),
        ];
    }

    public function validateOptions(array $options): array
    {
        $errors = parent::validateOptions($options);
        $min = $options['min'] ?? null;
        $max = $options['max'] ?? null;
        if (!is_numeric($min) && !is_numeric($max)) {
            $errors['min'] = Texts::t('Set a minimum, a maximum or both.');
        } elseif (is_numeric($min) && is_numeric($max) && (float) $min > (float) $max) {
            $errors['max'] = Texts::t('Maximum must be greater than or equal to minimum.');
        }

        return $errors;
    }

    public function evaluate(mixed $value, array $options, RuleContext $context): RuleOutcome
    {
        $exclusive = (bool) ($options['exclusive'] ?? false);
        $min = is_numeric($options['min'] ?? null) ? (float) $options['min'] : null;
        $max = is_numeric($options['max'] ?? null) ? (float) $options['max'] : null;

        foreach (ValueNormalizer::items($value) as $item) {
            if (ValueNormalizer::isEmpty($item)) {
                continue;
            }
            $number = ValueNormalizer::toNumber($item);
            if ($number === null) {
                return RuleOutcome::fail($this->message($context, '{field} must be a number, but is "{value}".', ['{value}' => self::shorten($item)]));
            }
            if (!empty($options['integer_only']) && floor($number) !== $number) {
                return RuleOutcome::fail($this->message($context, '{field} must be a whole number, but is {value}.', ['{value}' => self::fmt($number)]));
            }
            $tooLow = $min !== null && ($exclusive ? $number <= $min : $number < $min);
            $tooHigh = $max !== null && ($exclusive ? $number >= $max : $number > $max);
            if ($tooLow || $tooHigh) {
                return RuleOutcome::fail($this->message($context, '{field} is {value}; it must be {range}.', [
                    '{value}' => self::fmt($number),
                    '{range}' => self::describe($min, $max, $exclusive),
                ]));
            }
        }

        return RuleOutcome::pass();
    }

    private static function describe(?float $min, ?float $max, bool $exclusive): string
    {
        if ($min !== null && $max !== null) {
            $params = ['{min}' => self::fmt($min), '{max}' => self::fmt($max)];

            return $exclusive ? Texts::t('between {min} and {max} (exclusive)', $params) : Texts::t('between {min} and {max}', $params);
        }
        if ($min !== null) {
            return $exclusive ? Texts::t('greater than {min}', ['{min}' => self::fmt($min)]) : Texts::t('at least {min}', ['{min}' => self::fmt($min)]);
        }

        return $exclusive ? Texts::t('less than {max}', ['{max}' => self::fmt((float) $max)]) : Texts::t('at most {max}', ['{max}' => self::fmt((float) $max)]);
    }

    private static function fmt(float $n): string
    {
        return rtrim(rtrim(number_format($n, 4, '.', ''), '0'), '.');
    }
}
