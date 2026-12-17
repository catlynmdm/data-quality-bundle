<?php

declare(strict_types=1);

namespace Catlyn\DataQualityBundle\Rule\Type;

use Catlyn\DataQualityBundle\I18n\Texts;
use Catlyn\DataQualityBundle\Rule\AbstractRuleType;
use Catlyn\DataQualityBundle\Rule\OptionField;
use Catlyn\DataQualityBundle\Rule\RuleContext;
use Catlyn\DataQualityBundle\Rule\RuleOutcome;
use Catlyn\DataQualityBundle\Rule\ValueNormalizer;

final class AlphanumericRule extends AbstractRuleType
{
    public function getType(): string
    {
        return 'alphanumeric';
    }

    public function getLabel(): string
    {
        return 'Alphanumeric';
    }

    public function getDescription(): string
    {
        return 'Only letters and digits, with optional spaces and extra characters. Typical for SKUs, codes and handles.';
    }

    public function getCategory(): string
    {
        return 'Format';
    }

    public function getOptionFields(): array
    {
        return [
            OptionField::make('charset', 'Characters', OptionField::SELECT)->choices([
                'alnum' => 'Letters and digits',
                'alpha' => 'Letters only',
                'numeric' => 'Digits only',
            ])->default('alnum'),
            OptionField::make('allow_spaces', 'Allow spaces', OptionField::BOOLEAN)->default(false),
            OptionField::make('extra_chars', 'Also allow these characters', OptionField::TEXT)->placeholder('-_.')->default(''),
            OptionField::make('letters', 'Letters', OptionField::SELECT)->choices([
                'ascii' => 'A–Z only',
                'unicode' => 'Any language (ä, é, ß, …)',
            ])->default('ascii')->advanced(),
            OptionField::make('case', 'Letter case', OptionField::SELECT)->choices([
                'any' => 'Any', 'upper' => 'Upper case only', 'lower' => 'Lower case only',
            ])->default('any')->advanced(),
            OptionField::make('require_mix', 'Must contain both letters and digits', OptionField::BOOLEAN)->default(false)->advanced(),
        ];
    }

    public function evaluate(mixed $value, array $options, RuleContext $context): RuleOutcome
    {
        $text = ValueNormalizer::toText($value);
        if ($text === '') {
            return RuleOutcome::notApplicable();
        }

        $unicode = ($options['letters'] ?? 'ascii') === 'unicode';
        $case = (string) ($options['case'] ?? 'any');
        $letters = match ($case) {
            'upper' => $unicode ? '\p{Lu}' : 'A-Z',
            'lower' => $unicode ? '\p{Ll}' : 'a-z',
            default => $unicode ? '\p{L}' : 'A-Za-z',
        };
        $class = match ($options['charset'] ?? 'alnum') {
            'alpha' => $letters,
            'numeric' => '0-9',
            default => $letters.'0-9',
        };
        if (!empty($options['allow_spaces'])) {
            $class .= ' ';
        }
        $class .= preg_quote((string) ($options['extra_chars'] ?? ''), '/');

        if (!preg_match('/^['.$class.']+$/u', $text)) {
            $bad = array_slice(array_unique(mb_str_split((string) preg_replace('/['.$class.']/u', '', $text))), 0, 6);
            $chars = implode(' ', array_map(static fn ($c) => $c === ' ' ? Texts::t('(space)') : $c, $bad));

            return RuleOutcome::fail($this->message($context, '{field} contains characters that are not allowed: {chars}. Remove them.', [
                '{chars}' => $chars,
            ]));
        }

        if (!empty($options['require_mix']) && !(preg_match('/\p{L}/u', $text) && preg_match('/\d/', $text))) {
            return RuleOutcome::fail($this->message($context, '{field} must contain both letters and digits.'));
        }

        return RuleOutcome::pass();
    }
}
