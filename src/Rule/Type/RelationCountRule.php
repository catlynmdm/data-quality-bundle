<?php

declare(strict_types=1);

namespace Catlyn\DataQualityBundle\Rule\Type;

use Catlyn\DataQualityBundle\I18n\Texts;
use Catlyn\DataQualityBundle\Rule\AbstractRuleType;
use Catlyn\DataQualityBundle\Rule\OptionField;
use Catlyn\DataQualityBundle\Rule\RuleContext;
use Catlyn\DataQualityBundle\Rule\RuleOutcome;
use Catlyn\DataQualityBundle\Rule\ValueNormalizer;
use Catlyn\Model\Asset;
use Catlyn\Model\DataObject;
use Catlyn\Model\DataObject\Data\ElementMetadata;
use Catlyn\Model\DataObject\Data\Hotspotimage;
use Catlyn\Model\DataObject\Data\ObjectMetadata;
use Catlyn\Model\Document;
use Catlyn\Model\Element\ElementInterface;

final class RelationCountRule extends AbstractRuleType
{
    public function getType(): string
    {
        return 'relation_count';
    }

    public function getLabel(): string
    {
        return 'Relations / assets count';
    }

    public function getDescription(): string
    {
        return 'Counts linked objects, assets or documents (e.g. "at least 3 images", "exactly one category"). Unpublished objects can be ignored.';
    }

    public function getCategory(): string
    {
        return 'Completeness';
    }

    public function getOptionFields(): array
    {
        return [
            OptionField::make('min', 'At least', OptionField::INTEGER)->default(1),
            OptionField::make('max', 'At most', OptionField::INTEGER),
            OptionField::make('element_type', 'Count only', OptionField::SELECT)->choices([
                'any' => 'Anything linked', 'asset' => 'Assets', 'image' => 'Images', 'object' => 'Data objects', 'document' => 'Documents',
            ])->default('any'),
            OptionField::make('published_only', 'Ignore unpublished objects', OptionField::BOOLEAN)->default(true)->advanced(),
            OptionField::make('object_class', 'Only objects of class', OptionField::TEXT)->placeholder('Category')->advanced()
                ->showIf('element_type', ['object']),
        ];
    }

    public function validateOptions(array $options): array
    {
        $errors = parent::validateOptions($options);
        $min = $options['min'] ?? null;
        $max = $options['max'] ?? null;
        foreach (['min' => $min, 'max' => $max] as $key => $value) {
            if (!isset($errors[$key]) && is_numeric($value) && (int) $value < 0) {
                $errors[$key] = Texts::t('A count can\'t be negative.');
            }
        }
        if (!$errors && is_numeric($min) && is_numeric($max) && (int) $min > (int) $max) {
            $errors['max'] = Texts::t('Maximum must be greater than or equal to minimum.');
        }

        return $errors;
    }

    public function skipsEmptyValues(): bool
    {
        return false;
    }

    public function evaluate(mixed $value, array $options, RuleContext $context): RuleOutcome
    {
        $type = (string) ($options['element_type'] ?? 'any');
        $count = 0;
        foreach (ValueNormalizer::items($value) as $item) {
            $element = self::unwrap($item);
            if ($element && self::matches($element, $type, $options)) {
                ++$count;
            }
        }

        $min = is_numeric($options['min'] ?? null) ? (int) $options['min'] : null;
        $max = is_numeric($options['max'] ?? null) ? (int) $options['max'] : null;
        $noun = Texts::t(['any' => 'linked items', 'asset' => 'assets', 'image' => 'images', 'object' => 'linked objects', 'document' => 'documents'][$type] ?? 'items');

        if ($min !== null && $count < $min) {
            $msg = $this->message($context, '{field} has {count} {noun}; at least {min} are needed. Add {missing} more.', [
                '{count}' => $count, '{noun}' => $noun, '{min}' => $min, '{missing}' => $min - $count,
            ]);

            return $min > 0 ? RuleOutcome::partial($count / $min, $msg) : RuleOutcome::fail($msg);
        }
        if ($max !== null && $count > $max) {
            return RuleOutcome::fail($this->message($context, '{field} has {count} {noun}; at most {max} are allowed. Remove {extra}.', [
                '{count}' => $count, '{noun}' => $noun, '{max}' => $max, '{extra}' => $count - $max,
            ]));
        }

        return RuleOutcome::pass();
    }

    public static function unwrap(mixed $item): ?ElementInterface
    {
        return match (true) {
            $item instanceof ElementInterface => $item,
            $item instanceof Hotspotimage => $item->getImage(),
            $item instanceof ObjectMetadata => $item->getObject(),
            $item instanceof ElementMetadata => $item->getElement(),
            default => null,
        };
    }

    private static function matches(ElementInterface $element, string $type, array $options): bool
    {
        $ok = match ($type) {
            'asset' => $element instanceof Asset,
            'image' => $element instanceof Asset\Image,
            'object' => $element instanceof DataObject\AbstractObject,
            'document' => $element instanceof Document,
            default => true,
        };
        if (!$ok) {
            return false;
        }
        if ($element instanceof DataObject\Concrete) {
            if (($options['published_only'] ?? true) && !$element->isPublished()) {
                return false;
            }
            $class = trim((string) ($options['object_class'] ?? ''));
            if ($class !== '' && strcasecmp($element->getClassName(), $class) !== 0) {
                return false;
            }
        }

        return true;
    }
}
