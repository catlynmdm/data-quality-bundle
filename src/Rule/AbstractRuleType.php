<?php

declare(strict_types=1);

namespace Catlyn\DataQualityBundle\Rule;

use Catlyn\DataQualityBundle\I18n\Texts;

abstract class AbstractRuleType implements RuleTypeInterface
{
    public function getOptionFields(): array
    {
        return [];
    }

    public function validateOptions(array $options): array
    {
        $errors = [];
        foreach ($this->getOptionFields() as $field) {
            $value = $options[$field->name] ?? null;
            $missing = $value === null || $value === '' || $value === [];
            if ($field->required && $missing && !$this->isHidden($field, $options)) {
                $errors[$field->name] = Texts::t('{label} is required.', ['{label}' => Texts::t($field->label)]);
                continue;
            }
            if ($missing) {
                continue;
            }
            if (in_array($field->type, [OptionField::NUMBER, OptionField::INTEGER], true) && !is_numeric($value)) {
                $errors[$field->name] = Texts::t('{label} must be a number.', ['{label}' => Texts::t($field->label)]);
            }
            if ($field->type === OptionField::SELECT && $field->choices && !array_key_exists((string) $value, $field->choices)) {
                $errors[$field->name] = Texts::t('Pick one of the listed values for {label}.', ['{label}' => Texts::t($field->label)]);
            }
        }

        return $errors;
    }

    public function skipsEmptyValues(): bool
    {
        return true;
    }

    public function requiresField(): bool
    {
        return true;
    }

    protected function message(RuleContext $context, string $default, array $params = []): string
    {
        // a message typed by the user stays as typed; the built-in default is translated
        $template = $context->rule->message ?: Texts::t($default);
        $params = ['{field}' => $context->label()] + $params;

        return strtr($template, array_map(static fn ($v) => is_scalar($v) ? (string) $v : '', $params));
    }

    protected function isHidden(OptionField $field, array $options): bool
    {
        foreach ($field->showIf as $option => $values) {
            if (!in_array((string) ($options[$option] ?? ''), array_map('strval', $values), true)) {
                return true;
            }
        }

        return false;
    }

    protected static function shorten(mixed $value, int $max = 40): string
    {
        $text = ValueNormalizer::plainText($value);

        return mb_strlen($text) > $max ? mb_substr($text, 0, $max - 1).'…' : $text;
    }
}
