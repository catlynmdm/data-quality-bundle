<?php

declare(strict_types=1);

namespace Catlyn\DataQualityBundle\Rule\Type;

use Catlyn\DataQualityBundle\I18n\Texts;
use Catlyn\DataQualityBundle\Rule\AbstractRuleType;
use Catlyn\DataQualityBundle\Rule\OptionField;
use Catlyn\DataQualityBundle\Rule\RuleContext;
use Catlyn\DataQualityBundle\Rule\RuleOutcome;
use Catlyn\DataQualityBundle\Rule\ValueNormalizer;

final class LengthRule extends AbstractRuleType
{
    private const UNITS = ['characters' => 'characters', 'words' => 'words', 'items' => 'items'];

    public function getType(): string
    {
        return 'length';
    }

    public function getLabel(): string
    {
        return 'Length / word count';
    }

    public function getDescription(): string
    {
        return 'Minimum and maximum length in characters, words or list items. HTML tags are ignored.';
    }

    public function getCategory(): string
    {
        return 'Content';
    }

    public function getOptionFields(): array
    {
        return [
            OptionField::make('unit', 'Count', OptionField::SELECT)->choices(self::UNITS)->default('characters'),
            OptionField::make('min', 'Minimum', OptionField::INTEGER),
            OptionField::make('max', 'Maximum', OptionField::INTEGER),
            OptionField::make('partial_credit', 'Give partial credit when too short', OptionField::BOOLEAN)
                ->help('A 60-word text with a minimum of 100 words scores 60% of this rule.')->default(true)->advanced(),
        ];
    }

    public function validateOptions(array $options): array
    {
        $errors = parent::validateOptions($options);
        $min = $options['min'] ?? null;
        $max = $options['max'] ?? null;
        if (($min === null || $min === '') && ($max === null || $max === '')) {
            $errors['min'] = Texts::t('Set a minimum, a maximum or both.');
        } elseif (is_numeric($min) && is_numeric($max) && (int) $min > (int) $max) {
            $errors['max'] = Texts::t('Maximum must be greater than or equal to minimum.');
        }

        return $errors;
    }

    public function evaluate(mixed $value, array $options, RuleContext $context): RuleOutcome
    {
        $unit = (string) ($options['unit'] ?? 'characters');
        $length = match ($unit) {
            'items' => count(array_filter(ValueNormalizer::items($value), static fn ($i) => !ValueNormalizer::isEmpty($i))),
            'words' => self::words(ValueNormalizer::plainText($value)),
            default => mb_strlen(ValueNormalizer::plainText($value)),
        };
        $min = is_numeric($options['min'] ?? null) ? (int) $options['min'] : null;
        $max = is_numeric($options['max'] ?? null) ? (int) $options['max'] : null;

        if ($min !== null && $length < $min) {
            $msg = $this->message($context, '{field} has {length} {unit}; at least {min} are needed. Add {missing} more.', [
                '{length}' => $length, '{unit}' => Texts::t($unit), '{min}' => $min, '{missing}' => $min - $length,
            ]);

            return ($options['partial_credit'] ?? true) && $min > 0
                ? RuleOutcome::partial($length / $min, $msg)
                : RuleOutcome::fail($msg);
        }
        if ($max !== null && $length > $max) {
            return RuleOutcome::fail($this->message($context, '{field} has {length} {unit}; the maximum is {max}. Shorten it by {extra}.', [
                '{length}' => $length, '{unit}' => Texts::t($unit), '{max}' => $max, '{extra}' => $length - $max,
            ]));
        }

        return RuleOutcome::pass();
    }

    private static function words(string $text): int
    {
        return $text === '' ? 0 : count(preg_split('/\s+/u', $text) ?: []);
    }
}
