<?php

declare(strict_types=1);

namespace Catlyn\DataQualityBundle\Rule\Type;

use Catlyn\DataQualityBundle\Rule\AbstractRuleType;
use Catlyn\DataQualityBundle\Rule\Comparator;
use Catlyn\DataQualityBundle\Rule\OptionField;
use Catlyn\DataQualityBundle\Rule\RuleContext;
use Catlyn\DataQualityBundle\Rule\RuleOutcome;
use Catlyn\DataQualityBundle\Rule\ValueNormalizer;

final class AllowedValuesRule extends AbstractRuleType
{
    public function getType(): string
    {
        return 'allowed_values';
    }

    public function getLabel(): string
    {
        return 'Allowed values (enum)';
    }

    public function getDescription(): string
    {
        return 'The value must be one of a fixed list, or must not be one of a blocked list.';
    }

    public function getCategory(): string
    {
        return 'Values';
    }

    public function getOptionFields(): array
    {
        return [
            OptionField::make('values', 'Values', OptionField::TAGS, true)
                ->help('Press Enter after each value. For select fields, pick "Suggest rules" to prefill the options.'),
            OptionField::make('mode', 'Mode', OptionField::SELECT)
                ->choices(['allow' => 'Only these values are allowed', 'deny' => 'These values are not allowed'])->default('allow'),
            OptionField::make('case_sensitive', 'Case sensitive', OptionField::BOOLEAN)->default(false)->advanced(),
        ];
    }

    public function evaluate(mixed $value, array $options, RuleContext $context): RuleOutcome
    {
        $caseSensitive = (bool) ($options['case_sensitive'] ?? false);
        $list = array_map(static fn ($v) => $caseSensitive ? trim((string) $v) : Comparator::normalize($v), (array) ($options['values'] ?? []));
        $deny = ($options['mode'] ?? 'allow') === 'deny';

        $bad = [];
        foreach (ValueNormalizer::items(ValueNormalizer::scalar($value)) as $item) {
            if (ValueNormalizer::isEmpty($item)) {
                continue;
            }
            $needle = $caseSensitive ? trim((string) $item) : Comparator::normalize($item);
            if (in_array($needle, $list, true) === $deny) {
                $bad[] = self::shorten($item, 30);
            }
        }

        if ($bad === []) {
            return RuleOutcome::pass();
        }

        return $deny
            ? RuleOutcome::fail($this->message($context, '{field} uses a value that is not allowed: "{value}". Choose another value.', ['{value}' => implode('", "', $bad)]))
            : RuleOutcome::fail($this->message($context, '{field} has "{value}", which is not in the allowed list. Use one of: {allowed}.', [
                '{value}' => implode('", "', $bad),
                '{allowed}' => implode(', ', array_slice((array) ($options['values'] ?? []), 0, 8)).(count((array) ($options['values'] ?? [])) > 8 ? ', …' : ''),
            ]));
    }
}
