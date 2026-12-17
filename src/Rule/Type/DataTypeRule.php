<?php

declare(strict_types=1);

namespace Catlyn\DataQualityBundle\Rule\Type;

use Catlyn\DataQualityBundle\I18n\Texts;
use Catlyn\DataQualityBundle\Rule\AbstractRuleType;
use Catlyn\DataQualityBundle\Rule\OptionField;
use Catlyn\DataQualityBundle\Rule\RuleContext;
use Catlyn\DataQualityBundle\Rule\RuleOutcome;
use Catlyn\DataQualityBundle\Rule\ValueNormalizer;

final class DataTypeRule extends AbstractRuleType
{
    public const TYPES = [
        'text' => 'Text',
        'integer' => 'Whole number',
        'decimal' => 'Decimal number',
        'boolean' => 'Yes / No',
        'date' => 'Date',
        'email' => 'Email address',
        'url' => 'Web address (URL)',
        'json' => 'JSON',
        'uuid' => 'UUID',
        'hex_color' => 'Hex colour (#RRGGBB)',
    ];

    public function getType(): string
    {
        return 'data_type';
    }

    public function getLabel(): string
    {
        return 'Data type';
    }

    public function getDescription(): string
    {
        return 'Checks the value is of the expected kind, e.g. a whole number, email or URL. Useful for free-text fields filled by imports.';
    }

    public function getCategory(): string
    {
        return 'Format';
    }

    public function getOptionFields(): array
    {
        return [
            OptionField::make('expected', 'Expected type', OptionField::SELECT, true)->choices(self::TYPES)->default('text'),
        ];
    }

    public function evaluate(mixed $value, array $options, RuleContext $context): RuleOutcome
    {
        $expected = (string) ($options['expected'] ?? 'text');
        $invalid = [];
        foreach (ValueNormalizer::items($value) as $item) {
            if (!ValueNormalizer::isEmpty($item) && !$this->isValid($item, $expected)) {
                $invalid[] = self::shorten($item, 30);
            }
        }

        if ($invalid === []) {
            return RuleOutcome::pass();
        }

        return RuleOutcome::fail($this->message($context, '{field} must be {type}. "{value}" is not.', [
            // the lower-case phrase is its own catalog key, so languages that capitalise nouns can do so
            '{type}' => isset(self::TYPES[$expected]) ? Texts::t(mb_strtolower(self::TYPES[$expected])) : mb_strtolower($expected),
            '{value}' => implode('", "', array_slice($invalid, 0, 3)),
        ]));
    }

    private function isValid(mixed $value, string $expected): bool
    {
        $scalar = ValueNormalizer::scalar($value);
        $text = is_scalar($scalar) ? trim((string) $scalar) : '';

        return match ($expected) {
            'text' => is_string($scalar) || is_numeric($scalar),
            'integer' => is_int($scalar) || (is_float($scalar) && floor($scalar) === $scalar) || (bool) preg_match('/^-?\d+$/', $text),
            'decimal' => ValueNormalizer::toNumber($scalar) !== null,
            'boolean' => is_bool($scalar) || in_array(mb_strtolower($text), ['0', '1', 'true', 'false', 'yes', 'no'], true),
            'date' => $value instanceof \DateTimeInterface || ($text !== '' && ValueNormalizer::toDate($text) !== null && (bool) preg_match('/\d/', $text)),
            'email' => filter_var($text, FILTER_VALIDATE_EMAIL) !== false,
            'url' => filter_var($text, FILTER_VALIDATE_URL) !== false && (bool) preg_match('#^https?://#i', $text),
            'json' => $text !== '' && self::isJson($text),
            'uuid' => (bool) preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/i', $text),
            'hex_color' => (bool) preg_match('/^#?(?:[0-9a-f]{3}|[0-9a-f]{6})$/i', $text),
            default => true,
        };
    }

    private static function isJson(string $json): bool
    {
        if (function_exists('json_validate')) {
            return json_validate($json);
        }
        json_decode($json);

        return json_last_error() === JSON_ERROR_NONE;
    }
}
