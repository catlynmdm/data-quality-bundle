<?php

declare(strict_types=1);

namespace Catlyn\DataQualityBundle\Rule\Type;

use Catlyn\DataQualityBundle\I18n\Texts;
use Catlyn\DataQualityBundle\Rule\AbstractRuleType;
use Catlyn\DataQualityBundle\Rule\OptionField;
use Catlyn\DataQualityBundle\Rule\RuleContext;
use Catlyn\DataQualityBundle\Rule\RuleOutcome;
use Catlyn\DataQualityBundle\Rule\ValueNormalizer;

final class RegexRule extends AbstractRuleType
{
    public function getType(): string
    {
        return 'regex';
    }

    public function getLabel(): string
    {
        return 'Pattern (regular expression)';
    }

    public function getDescription(): string
    {
        return 'The value must match a pattern, e.g. an SKU format like ABC-12345.';
    }

    public function getCategory(): string
    {
        return 'Format';
    }

    public function getOptionFields(): array
    {
        return [
            OptionField::make('pattern', 'Pattern', OptionField::TEXT, true)
                ->placeholder('^[A-Z]{3}-\d{5}$')
                ->help('Write the pattern without delimiters. Unicode is supported.'),
            OptionField::make('hint', 'Example of a valid value', OptionField::TEXT)
                ->placeholder('ABC-12345')->help('Shown to editors in the error so they know how to fix it.'),
            OptionField::make('ignore_case', 'Ignore upper/lower case', OptionField::BOOLEAN)->default(false)->advanced(),
            OptionField::make('negate', 'Fail when the pattern matches', OptionField::BOOLEAN)->default(false)->advanced(),
        ];
    }

    public function validateOptions(array $options): array
    {
        $errors = parent::validateOptions($options);
        if (!isset($errors['pattern']) && self::compile($options) === null) {
            $errors['pattern'] = Texts::t('This pattern is not valid. Check brackets and escape special characters with a backslash.');
        }

        return $errors;
    }

    public function evaluate(mixed $value, array $options, RuleContext $context): RuleOutcome
    {
        $regex = self::compile($options);
        if ($regex === null) {
            return RuleOutcome::fail(Texts::t('The pattern of this rule is invalid. Ask an administrator to fix the rule.'));
        }
        $negate = (bool) ($options['negate'] ?? false);

        foreach (ValueNormalizer::items(ValueNormalizer::scalar($value)) as $item) {
            $text = ValueNormalizer::toText($item);
            if ($text === '') {
                continue;
            }
            if (((bool) preg_match($regex, $text)) === $negate) {
                $hint = trim((string) ($options['hint'] ?? ''));
                $params = ['{value}' => self::shorten($text), '{hint}' => $hint];
                if ($negate) {
                    return RuleOutcome::fail($this->message($context, '{field} contains a format that is not allowed: "{value}".', $params));
                }

                return RuleOutcome::fail($hint !== ''
                    ? $this->message($context, '{field} has the wrong format: "{value}". Example of a valid value: {hint}.', $params)
                    : $this->message($context, '{field} has the wrong format: "{value}".', $params));
            }
        }

        return RuleOutcome::pass();
    }

    private static function compile(array $options): ?string
    {
        $pattern = (string) ($options['pattern'] ?? '');
        if ($pattern === '') {
            return null;
        }
        $regex = '~'.str_replace('~', '\~', $pattern).'~u'.(!empty($options['ignore_case']) ? 'i' : '');

        set_error_handler(static fn () => true);
        try {
            $ok = @preg_match($regex, '') !== false;
        } finally {
            restore_error_handler();
        }

        return $ok ? $regex : null;
    }
}
