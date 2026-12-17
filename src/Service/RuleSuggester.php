<?php

declare(strict_types=1);

namespace Catlyn\DataQualityBundle\Service;

use Catlyn\DataQualityBundle\Field\FieldCatalog;
use Catlyn\DataQualityBundle\I18n\Texts;

/**
 * Starter rules derived from the class definition, so most users only review and click "Add".
 */
class RuleSuggester
{
    private const MEDIA = ['image', 'hotspotimage', 'imageGallery'];
    private const RELATIONS = ['manyToManyRelation', 'manyToManyObjectRelation', 'advancedManyToManyRelation', 'advancedManyToManyObjectRelation', 'manyToOneRelation'];
    private const LONG_TEXT = ['wysiwyg', 'textarea'];
    private const MAX = 40;

    public function __construct(private readonly FieldCatalog $catalog)
    {
    }

    public function suggest(string $classId, array $existingRules = []): array
    {
        $taken = [];
        foreach ($existingRules as $r) {
            $taken[$r->type.'|'.$r->fieldPath] = true;
        }

        $out = [];
        $add = static function (array $s) use (&$out, $taken): void {
            if (!isset($taken[$s['type'].'|'.$s['fieldPath']])) {
                $out[] = $s + ['options' => [], 'blocking' => false];
            }
        };

        foreach ($this->catalog->forClass($classId) as $path => $f) {
            if (!empty($f['container'])) {
                continue;
            }
            $type = (string) $f['fieldtype'];
            $name = mb_strtolower($path);
            $label = (string) $f['label'];
            $meta = $f['meta'] ?? [];
            $topLevel = !str_contains($path, ':');

            if (!empty($f['mandatory']) || in_array($type, self::MEDIA, true)) {
                $add(['type' => 'required', 'fieldPath' => $path, 'name' => Texts::t('{label} is filled', ['{label}' => $label]), 'weight' => !empty($f['mandatory']) ? 10 : 8,
                    'reason' => !empty($f['mandatory']) ? Texts::t('Field is mandatory in the class') : Texts::t('Products sell better with images'), 'blocking' => !empty($f['mandatory'])]);
            }
            if (!empty($meta['options']) && in_array($type, ['select', 'multiselect'], true)) {
                $add(['type' => 'allowed_values', 'fieldPath' => $path, 'name' => Texts::t('{label} uses a known value', ['{label}' => $label]), 'weight' => 4,
                    'options' => ['values' => $meta['options'], 'mode' => 'allow'], 'reason' => Texts::t('Catches values set by imports that are not in the option list')]);
            }
            if (isset($meta['min']) || isset($meta['max'])) {
                if ($meta['min'] !== null || $meta['max'] !== null) {
                    $add(['type' => 'numeric_range', 'fieldPath' => $path, 'name' => Texts::t('{label} is in range', ['{label}' => $label]), 'weight' => 4,
                        'options' => ['min' => $meta['min'], 'max' => $meta['max'], 'integer_only' => (bool) ($meta['integer'] ?? false)], 'reason' => Texts::t('Uses the min/max from the class')]);
                }
            }
            if (!empty($meta['regex'])) {
                $add(['type' => 'regex', 'fieldPath' => $path, 'name' => Texts::t('{label} has the right format', ['{label}' => $label]), 'weight' => 4,
                    'options' => ['pattern' => trim((string) $meta['regex'], '/')], 'reason' => Texts::t('Uses the pattern from the class')]);
            }
            if (in_array($type, self::MEDIA, true)) {
                $add(['type' => 'image_quality', 'fieldPath' => $path, 'name' => Texts::t('{label} is high resolution', ['{label}' => $label]), 'weight' => 5,
                    'options' => ['min_width' => 1000, 'min_height' => 1000], 'reason' => Texts::t('Most marketplaces need 1000 × 1000 px')]);
            }
            if (in_array($type, self::LONG_TEXT, true) && preg_match('/desc|text|body|story|copy/', $name)) {
                $add(['type' => 'length', 'fieldPath' => $path, 'name' => Texts::t('{label} is detailed enough', ['{label}' => $label]), 'weight' => 6,
                    'options' => ['unit' => 'words', 'min' => 50, 'partial_credit' => true], 'reason' => Texts::t('Short descriptions convert and rank worse')]);
                $add(['type' => 'forbidden_words', 'fieldPath' => $path, 'name' => Texts::t('{label} has no placeholder text', ['{label}' => $label]), 'weight' => 3,
                    'options' => ['words' => ['lorem ipsum', 'tbd', 'todo', 'xxx'], 'whole_word' => true], 'reason' => Texts::t('Catches unfinished copy')]);
            }
            if (in_array($type, ['input', 'numeric'], true) && preg_match('/(^|[^a-z])(ean|gtin|upc|barcode)/', $name)) {
                $add(['type' => 'gtin', 'fieldPath' => $path, 'name' => Texts::t('{label} is a valid barcode', ['{label}' => $label]), 'weight' => 6, 'reason' => Texts::t('Field name looks like a barcode')]);
            }
            if ($topLevel && $type === 'input' && preg_match('/^(sku|ean|gtin|mpn|productnumber|articlenumber|itemnumber|code)$/', $name)) {
                $add(['type' => 'unique', 'fieldPath' => $path, 'name' => Texts::t('{label} is unique', ['{label}' => $label]), 'weight' => 6, 'blocking' => true, 'reason' => Texts::t('Identifiers must not repeat')]);
            }
            if ($type === 'input' && preg_match('/^(sku|mpn|productnumber|articlenumber|itemnumber|code)$/', $name)) {
                $add(['type' => 'alphanumeric', 'fieldPath' => $path, 'name' => Texts::t('{label} uses safe characters', ['{label}' => $label]), 'weight' => 3,
                    'options' => ['charset' => 'alnum', 'allow_spaces' => false, 'extra_chars' => '-_.'], 'reason' => Texts::t('Identifiers should not contain spaces or symbols')]);
            }
            if (in_array($type, self::RELATIONS, true) && preg_match('/categor/', $name)) {
                $add(['type' => 'relation_count', 'fieldPath' => $path, 'name' => Texts::t('{label} is assigned', ['{label}' => $label]), 'weight' => 6,
                    'options' => ['min' => 1, 'element_type' => 'object', 'published_only' => true], 'reason' => Texts::t('Uncategorised products are hard to find')]);
            }
            if (count($out) >= self::MAX) {
                break;
            }
        }

        return array_slice($out, 0, self::MAX);
    }
}
