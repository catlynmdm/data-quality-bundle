<?php

declare(strict_types=1);

namespace Catlyn\DataQualityBundle\Rule\Type;

use Catlyn\DataQualityBundle\I18n\Texts;
use Catlyn\DataQualityBundle\Rule\AbstractRuleType;
use Catlyn\DataQualityBundle\Rule\OptionField;
use Catlyn\DataQualityBundle\Rule\RuleContext;
use Catlyn\DataQualityBundle\Rule\RuleOutcome;
use Catlyn\DataQualityBundle\Rule\ValueNormalizer;

final class DateRangeRule extends AbstractRuleType
{
    public function getType(): string
    {
        return 'date_range';
    }

    public function getLabel(): string
    {
        return 'Date range';
    }

    public function getDescription(): string
    {
        return 'The date must fall in a window. Limits can be fixed (2027-01-01) or relative (today, -2 years, +6 months).';
    }

    public function getCategory(): string
    {
        return 'Values';
    }

    public function getOptionFields(): array
    {
        return [
            OptionField::make('min', 'Earliest date', OptionField::TEXT)->placeholder('-5 years')->help('A date or a relative value like "today" or "-1 year".'),
            OptionField::make('max', 'Latest date', OptionField::TEXT)->placeholder('+1 year'),
        ];
    }

    public function validateOptions(array $options): array
    {
        $errors = [];
        $min = trim((string) ($options['min'] ?? ''));
        $max = trim((string) ($options['max'] ?? ''));
        if ($min === '' && $max === '') {
            $errors['min'] = Texts::t('Set an earliest date, a latest date or both.');
        }
        foreach (['min' => $min, 'max' => $max] as $key => $raw) {
            if ($raw !== '' && self::resolve($raw) === null) {
                $errors[$key] = Texts::t('"{value}" is not a date we understand. Use 2027-01-31 or a phrase like "-1 year".', ['{value}' => $raw]);
            }
        }

        return $errors;
    }

    public function evaluate(mixed $value, array $options, RuleContext $context): RuleOutcome
    {
        $date = ValueNormalizer::toDate(ValueNormalizer::items($value)[0] ?? null);
        if ($date === null) {
            return RuleOutcome::fail($this->message($context, '{field} is not a valid date.'));
        }
        $min = self::resolve((string) ($options['min'] ?? ''));
        $max = self::resolve((string) ($options['max'] ?? ''), true);

        if ($min && $date < $min) {
            return RuleOutcome::fail($this->message($context, '{field} is {value}; it must be on or after {limit}.', [
                '{value}' => $date->format('Y-m-d'), '{limit}' => $min->format('Y-m-d'),
            ]));
        }
        if ($max && $date > $max) {
            return RuleOutcome::fail($this->message($context, '{field} is {value}; it must be on or before {limit}.', [
                '{value}' => $date->format('Y-m-d'), '{limit}' => $max->format('Y-m-d'),
            ]));
        }

        return RuleOutcome::pass();
    }

    private static function resolve(string $raw, bool $endOfDay = false): ?\DateTimeImmutable
    {
        $raw = trim($raw);
        if ($raw === '') {
            return null;
        }
        try {
            $date = new \DateTimeImmutable($raw);
        } catch (\Exception) {
            return null;
        }
        // relative day phrases should compare by calendar day, not by the current second
        return preg_match('/^\d{4}-\d{2}-\d{2}$/', $raw) || preg_match('/day|today|week|month|year/i', $raw)
            ? ($endOfDay ? $date->setTime(23, 59, 59) : $date->setTime(0, 0)) : $date;
    }
}
