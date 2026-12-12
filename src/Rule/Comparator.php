<?php

declare(strict_types=1);

namespace Catlyn\DataQualityBundle\Rule;

final class Comparator
{
    public const OPERATORS = [
        'not_empty' => 'has a value',
        'empty' => 'is empty',
        'equals' => 'equals',
        'not_equals' => 'does not equal',
        'in' => 'is one of',
        'not_in' => 'is not one of',
        'contains' => 'contains',
        'gt' => 'is greater than',
        'gte' => 'is at least',
        'lt' => 'is less than',
        'lte' => 'is at most',
    ];

    public static function needsValue(string $operator): bool
    {
        return !in_array($operator, ['empty', 'not_empty'], true);
    }

    public static function matches(mixed $actual, string $operator, mixed $expected): bool
    {
        switch ($operator) {
            case 'empty':
                return ValueNormalizer::isEmpty($actual);
            case 'not_empty':
                return !ValueNormalizer::isEmpty($actual);
            case 'in':
            case 'not_in':
                $hit = false;
                foreach (ValueNormalizer::items(ValueNormalizer::scalar($actual)) as $item) {
                    foreach (self::list($expected) as $candidate) {
                        if (self::same($item, $candidate)) {
                            $hit = true;
                            break 2;
                        }
                    }
                }

                return $operator === 'in' ? $hit : !$hit;
            case 'contains':
                return str_contains(mb_strtolower(ValueNormalizer::toText($actual)), mb_strtolower((string) $expected));
            case 'equals':
            case 'not_equals':
                $a = ValueNormalizer::scalar($actual);
                $equal = false;
                foreach (is_array($a) ? $a : [$a] as $item) {
                    if (self::same($item, $expected)) {
                        $equal = true;
                        break;
                    }
                }

                return $operator === 'equals' ? $equal : !$equal;
            case 'gt':
            case 'gte':
            case 'lt':
            case 'lte':
                $cmp = self::compare($actual, $expected);
                if ($cmp === null) {
                    return false;
                }

                return match ($operator) {
                    'gt' => $cmp > 0,
                    'gte' => $cmp >= 0,
                    'lt' => $cmp < 0,
                    'lte' => $cmp <= 0,
                };
        }

        return false;
    }

    /** Numeric compare first, dates second. Null when not comparable. */
    public static function compare(mixed $a, mixed $b): ?int
    {
        $na = ValueNormalizer::toNumber($a);
        $nb = ValueNormalizer::toNumber($b);
        if ($na !== null && $nb !== null) {
            return $na <=> $nb;
        }
        $da = ValueNormalizer::toDate($a);
        $db = ValueNormalizer::toDate($b);
        if ($da && $db) {
            return $da <=> $db;
        }

        return null;
    }

    /**
     * Text compares without case. Plain decimal numbers compare by value, so a price of 10 equals
     * "10", "10.0" and "10.00". Codes with leading zeros ("007") stay text.
     */
    private static function same(mixed $actual, mixed $expected): bool
    {
        $a = self::normalize($actual);
        $b = self::normalize($expected);
        if ($a === $b) {
            return true;
        }
        $decimal = '/^-?(?:0|[1-9]\d*)(?:\.\d+)?$/';

        return preg_match($decimal, $a) && preg_match($decimal, $b) && (float) $a === (float) $b;
    }

    public static function normalize(mixed $value): string
    {
        $value = ValueNormalizer::scalar($value);
        if (is_bool($value)) {
            return $value ? '1' : '0';
        }
        if (is_float($value) && floor($value) === $value) {
            return (string) (int) $value;
        }

        return mb_strtolower(trim(is_scalar($value) ? (string) $value : ''));
    }

    /** @return string[] */
    public static function list(mixed $value): array
    {
        if (is_string($value)) {
            $value = preg_split('/\s*[,\n]\s*/', $value) ?: [];
        }

        return array_values(array_filter(array_map([self::class, 'normalize'], (array) $value), static fn ($v) => $v !== ''));
    }
}
