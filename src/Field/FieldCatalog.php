<?php

declare(strict_types=1);

namespace Catlyn\DataQualityBundle\Field;

use Catlyn\DataQualityBundle\I18n\Texts;
use Catlyn\Model\DataObject\ClassDefinition;
use Catlyn\Model\DataObject\ClassDefinition\Data;
use Catlyn\Model\DataObject\Classificationstore;
use Catlyn\Model\DataObject\Fieldcollection;
use Catlyn\Model\DataObject\Objectbrick;

/**
 * Flat list of every checkable field of a class, including bricks, collections and
 * classification store keys. Used by the UI field picker and for locale detection.
 */
class FieldCatalog
{
    private const CONTAINER_TYPES = ['localizedfields', 'objectbricks', 'fieldcollections', 'classificationstore'];
    private const MAX_CLASSIFICATION_KEYS = 2000;

    /** @var array<string,array<string,array>> */
    private array $cache = [];

    /** @return array<string,array> keyed by path */
    public function forClass(string $classId): array
    {
        // names are in the interface language, so a worker serving several languages keeps one list each
        $key = $classId.'|'.Texts::language();
        if (isset($this->cache[$key])) {
            return $this->cache[$key];
        }
        $class = ClassDefinition::getById($classId);
        if (!$class) {
            return $this->cache[$key] = [];
        }

        $entries = [];
        foreach ($class->getFieldDefinitions() as $name => $def) {
            $this->collect($entries, $def, (string) $name, $class->getName() ?? $classId);
        }
        foreach ($entries as $path => $entry) {
            $entries[$path]['label'] = Texts::label((string) $entry['label']);
            $entries[$path]['group'] = implode(' › ', array_map(Texts::label(...), explode(' › ', (string) $entry['group'])));
        }

        return $this->cache[$key] = $entries;
    }

    public function get(string $classId, string $path): ?array
    {
        return $this->forClass($classId)[$path] ?? null;
    }

    public function isLocalized(string $classId, FieldPath $path): bool
    {
        return (bool) ($this->get($classId, $path->toString())['localized'] ?? false);
    }

    public function label(string $classId, string $path): string
    {
        return (string) ($this->get($classId, $path)['label'] ?? $path);
    }

    public function reset(): void
    {
        $this->cache = [];
    }

    private function collect(array &$entries, Data $def, string $name, string $group): void
    {
        if ($def instanceof Data\Localizedfields) {
            foreach ($def->getFieldDefinitions() as $childName => $child) {
                $entries[(string) $childName] = $this->entry((string) $childName, $child, $group, true);
            }

            return;
        }

        $entries[$name] = $this->entry($name, $def, $group, false);

        if ($def instanceof Data\Objectbricks) {
            foreach ($def->getAllowedTypes() as $brickType) {
                $brickDef = Objectbrick\Definition::getByKey($brickType);
                if (!$brickDef) {
                    continue;
                }
                $this->collectNested($entries, $brickDef->getFieldDefinitions(), 'brick', $name, $brickType, $brickDef->getTitle() ?: $brickType);
            }
        } elseif ($def instanceof Data\Fieldcollections) {
            foreach ($def->getAllowedTypes() as $fcType) {
                $fcDef = Fieldcollection\Definition::getByKey($fcType);
                if (!$fcDef) {
                    continue;
                }
                $this->collectNested($entries, $fcDef->getFieldDefinitions(), 'collection', $name, $fcType, $fcDef->getTitle() ?: $fcType);
            }
        } elseif ($def instanceof Data\Classificationstore) {
            $this->collectClassification($entries, $def, $name);
        }
    }

    private function collectNested(array &$entries, array $defs, string $kind, string $container, string $type, string $title): void
    {
        foreach ($defs as $childName => $child) {
            if ($child instanceof Data\Localizedfields) {
                foreach ($child->getFieldDefinitions() as $locName => $locChild) {
                    $path = sprintf('%s:%s.%s.%s', $kind, $container, $type, $locName);
                    $entries[$path] = $this->entry($path, $locChild, $title, true);
                }
                continue;
            }
            $path = sprintf('%s:%s.%s.%s', $kind, $container, $type, $childName);
            $entries[$path] = $this->entry($path, $child, $title, false);
        }
    }

    private function collectClassification(array &$entries, Data\Classificationstore $def, string $name): void
    {
        $groups = new Classificationstore\GroupConfig\Listing();
        $groups->setCondition('storeId = ?', [(int) $def->getStoreId()]);
        $groups->setOrderKey('name');
        $count = 0;
        foreach ($groups->load() as $group) {
            $relations = new Classificationstore\KeyGroupRelation\Listing();
            $relations->setCondition('groupId = ?', [$group->getId()]);
            $relations->setOrderKey('sorter');
            foreach ($relations->load() as $rel) {
                if (++$count > self::MAX_CLASSIFICATION_KEYS) {
                    return;
                }
                $path = sprintf('classification:%s.%d.%d', $name, $group->getId(), $rel->getKeyId());
                $entries[$path] = [
                    'path' => $path,
                    'label' => ($rel->getTitle() ?: $rel->getName()),
                    'group' => ($def->getTitle() ?: $name).' › '.$group->getName(),
                    'fieldtype' => $rel->getType(),
                    'localized' => (bool) $def->isLocalized(),
                    'mandatory' => (bool) $rel->isMandatory(),
                    'meta' => [],
                ];
            }
        }
    }

    private function entry(string $path, Data $def, string $group, bool $localized): array
    {
        $meta = [];
        if ($def instanceof Data\Select || $def instanceof Data\Multiselect) {
            $meta['options'] = array_values(array_filter(array_map(
                static fn ($o) => is_array($o) ? (string) ($o['value'] ?? '') : '',
                (array) ($def->getOptions() ?? []),
            ), static fn ($v) => $v !== ''));
        }
        if ($def instanceof Data\Numeric) {
            $meta['min'] = $def->getMinValue();
            $meta['max'] = $def->getMaxValue();
            $meta['integer'] = (bool) $def->getInteger();
        }
        if ($def instanceof Data\Input) {
            $meta['regex'] = $def->getRegex() ?: null;
            $meta['maxLength'] = $def->getColumnLength();
        }

        return [
            'path' => $path,
            'label' => $def->getTitle() ?: $def->getName(),
            'group' => $group,
            'fieldtype' => $def->getFieldtype(),
            'localized' => $localized,
            'mandatory' => (bool) $def->getMandatory(),
            'container' => in_array($def->getFieldtype(), self::CONTAINER_TYPES, true),
            'meta' => $meta,
        ];
    }
}
