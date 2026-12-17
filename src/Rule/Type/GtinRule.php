<?php

declare(strict_types=1);

namespace Catlyn\DataQualityBundle\Rule\Type;

use Catlyn\DataQualityBundle\I18n\Texts;
use Catlyn\DataQualityBundle\Rule\AbstractRuleType;
use Catlyn\DataQualityBundle\Rule\OptionField;
use Catlyn\DataQualityBundle\Rule\RuleContext;
use Catlyn\DataQualityBundle\Rule\RuleOutcome;
use Catlyn\DataQualityBundle\Rule\ValueNormalizer;

final class GtinRule extends AbstractRuleType
{
    public function getType(): string
    {
        return 'gtin';
    }

    public function getLabel(): string
    {
        return 'GTIN / EAN / UPC';
    }

    public function getDescription(): string
    {
        return 'Checks length and check digit of GTIN-8, UPC-A (12), EAN-13 and GTIN-14 barcodes.';
    }

    public function getCategory(): string
    {
        return 'Format';
    }

    public function getOptionFields(): array
    {
        return [
            OptionField::make('lengths', 'Accepted lengths', OptionField::TAGS)->default(['8', '12', '13', '14'])->advanced(),
        ];
    }

    public function validateOptions(array $options): array
    {
        $errors = parent::validateOptions($options);
        foreach ((array) ($options['lengths'] ?? []) as $length) {
            if (!is_scalar($length) || !ctype_digit((string) $length) || (int) $length < 1) {
                $errors['lengths'] = Texts::t('Accepted lengths must be whole numbers, for example 8, 12, 13 and 14.');
            }
        }

        return $errors;
    }

    public function evaluate(mixed $value, array $options, RuleContext $context): RuleOutcome
    {
        $lengths = array_map('intval', (array) ($options['lengths'] ?? [8, 12, 13, 14])) ?: [8, 12, 13, 14];
        foreach (ValueNormalizer::items(ValueNormalizer::scalar($value)) as $item) {
            $code = preg_replace('/[\s-]/', '', ValueNormalizer::toText($item));
            if ($code === '') {
                continue;
            }
            if (!ctype_digit($code) || !in_array(strlen($code), $lengths, true)) {
                return RuleOutcome::fail($this->message($context, '{field} "{value}" is not a valid barcode. It must have {lengths} digits.', [
                    '{value}' => self::shorten($code), '{lengths}' => implode(', ', $lengths),
                ]));
            }
            if (!self::checksumOk($code)) {
                return RuleOutcome::fail($this->message($context, '{field} "{value}" has a wrong check digit. Check the number for typos.', ['{value}' => $code]));
            }
        }

        return RuleOutcome::pass();
    }

    public static function checksumOk(string $code): bool
    {
        $digits = array_map('intval', str_split($code));
        $check = array_pop($digits);
        $sum = 0;
        foreach (array_reverse($digits) as $i => $d) {
            $sum += $i % 2 === 0 ? $d * 3 : $d;
        }

        return (10 - $sum % 10) % 10 === $check;
    }
}
