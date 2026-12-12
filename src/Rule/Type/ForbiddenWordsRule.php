<?php

declare(strict_types=1);

namespace Catlyn\DataQualityBundle\Rule\Type;

use Catlyn\DataQualityBundle\Rule\AbstractRuleType;
use Catlyn\DataQualityBundle\Rule\OptionField;
use Catlyn\DataQualityBundle\Rule\RuleContext;
use Catlyn\DataQualityBundle\Rule\RuleOutcome;
use Catlyn\DataQualityBundle\Rule\ValueNormalizer;

final class ForbiddenWordsRule extends AbstractRuleType
{
    public function getType(): string
    {
        return 'forbidden_words';
    }

    public function getLabel(): string
    {
        return 'Forbidden words / placeholders';
    }

    public function getDescription(): string
    {
        return 'Fails when text contains placeholder or banned words like "lorem ipsum", "TBD" or competitor names.';
    }

    public function getCategory(): string
    {
        return 'Content';
    }

    public function getOptionFields(): array
    {
        return [
            OptionField::make('words', 'Words or phrases', OptionField::TAGS, true)->default(['lorem ipsum', 'tbd', 'todo', 'xxx', 'test']),
            OptionField::make('whole_word', 'Match whole words only', OptionField::BOOLEAN)->default(true)->advanced(),
        ];
    }

    public function evaluate(mixed $value, array $options, RuleContext $context): RuleOutcome
    {
        $text = mb_strtolower(ValueNormalizer::plainText($value));
        $wholeWord = (bool) ($options['whole_word'] ?? true);
        $found = [];
        foreach ((array) ($options['words'] ?? []) as $word) {
            $word = mb_strtolower(trim((string) $word));
            if ($word === '') {
                continue;
            }
            $hit = $wholeWord
                ? (bool) preg_match('/(?<![\p{L}\p{N}])'.preg_quote($word, '/').'(?![\p{L}\p{N}])/u', $text)
                : str_contains($text, $word);
            if ($hit) {
                $found[] = $word;
            }
        }

        return $found === []
            ? RuleOutcome::pass()
            : RuleOutcome::fail($this->message($context, '{field} contains "{words}". Replace it with real content.', ['{words}' => implode('", "', $found)]));
    }
}
