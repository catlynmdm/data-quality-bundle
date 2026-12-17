<?php

declare(strict_types=1);

namespace Catlyn\DataQualityBundle\Rule\Type;

use Catlyn\DataQualityBundle\I18n\Texts;
use Catlyn\DataQualityBundle\Rule\AbstractRuleType;
use Catlyn\DataQualityBundle\Rule\ObjectRuleRegistry;
use Catlyn\DataQualityBundle\Rule\OptionField;
use Catlyn\DataQualityBundle\Rule\RuleContext;
use Catlyn\DataQualityBundle\Rule\RuleOutcome;

final class CustomServiceRule extends AbstractRuleType
{
    public function __construct(private readonly ObjectRuleRegistry $registry)
    {
    }

    public function getType(): string
    {
        return 'custom_service';
    }

    public function getLabel(): string
    {
        return 'Custom service';
    }

    public function getDescription(): string
    {
        return 'Runs a check written by your developers (a Symfony service implementing ObjectRuleInterface).';
    }

    public function getCategory(): string
    {
        return 'Advanced';
    }

    public function getOptionFields(): array
    {
        $choices = [];
        foreach ($this->registry->all() as $rule) {
            $choices[$rule->getName()] = $rule->getLabel();
        }

        return [
            OptionField::make('service', 'Check', OptionField::SELECT, true)->choices($choices)
                ->help($choices ? 'Pick one of the checks your developers registered.' : 'No custom checks are registered yet. See the README, section "Custom rules".'),
            OptionField::make('params', 'Settings (JSON)', OptionField::TEXTAREA)->placeholder('{"minStock": 5}')
                ->help('Passed to the check as options. Leave empty if the check has no settings.')->advanced(),
        ];
    }

    public function validateOptions(array $options): array
    {
        $errors = parent::validateOptions($options);
        $service = (string) ($options['service'] ?? '');
        if ($service !== '' && $this->registry->get($service) === null) {
            $errors['service'] = Texts::t('The check "{check}" is not installed here. Pick one from the list.', ['{check}' => $service]);
        }
        $params = trim((string) ($options['params'] ?? ''));
        if ($params !== '') {
            json_decode($params, true);
            if (json_last_error() !== JSON_ERROR_NONE) {
                $errors['params'] = Texts::t('Settings must be valid JSON, for example {"minStock": 5}.');
            }
        }

        return $errors;
    }

    public function skipsEmptyValues(): bool
    {
        return false;
    }

    public function requiresField(): bool
    {
        return false;
    }

    public function evaluate(mixed $value, array $options, RuleContext $context): RuleOutcome
    {
        $service = $this->registry->get((string) ($options['service'] ?? ''));
        if ($service === null) {
            return RuleOutcome::fail(Texts::t('The custom check "{check}" is not installed. Ask an administrator to fix this rule.', ['{check}' => (string) ($options['service'] ?? '')]));
        }
        $params = json_decode(trim((string) ($options['params'] ?? '')) ?: '{}', true);

        return $service->check($context, is_array($params) ? $params + ['value' => $value] : ['value' => $value]);
    }
}
