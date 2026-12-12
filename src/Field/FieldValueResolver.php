<?php

declare(strict_types=1);

namespace Catlyn\DataQualityBundle\Field;

use Catlyn\Model\DataObject\Classificationstore;
use Catlyn\Model\DataObject\Concrete;
use Catlyn\Model\DataObject\Fieldcollection;

class FieldValueResolver
{
    public function __construct(private readonly FieldCatalog $catalog)
    {
    }

    public function resolve(Concrete $object, string $path, ?string $locale): ResolvedValues
    {
        $p = FieldPath::parse($path);
        if ($p->field === '') {
            return ResolvedValues::single(null);
        }
        $locale = $this->catalog->isLocalized($object->getClassId(), $p) ? $locale : null;

        return match ($p->kind) {
            FieldPath::KIND_BRICK => $this->brick($object, $p, $locale),
            FieldPath::KIND_COLLECTION => $this->collection($object, $p, $locale),
            FieldPath::KIND_CLASSIFICATION => $this->classification($object, $p, $locale),
            default => ResolvedValues::single(self::read($object, $p->field, $locale)),
        };
    }

    private function brick(Concrete $object, FieldPath $p, ?string $locale): ResolvedValues
    {
        $container = self::read($object, $p->container, null);
        if (!is_object($container)) {
            return ResolvedValues::notApplicable();
        }
        $brick = self::read($container, $p->type, null);
        // a brick that is not added to the object means the rule does not apply
        if (!is_object($brick) || (method_exists($brick, 'getDoDelete') && $brick->getDoDelete())) {
            return ResolvedValues::notApplicable();
        }

        return ResolvedValues::single(self::read($brick, $p->field, $locale));
    }

    private function collection(Concrete $object, FieldPath $p, ?string $locale): ResolvedValues
    {
        $fc = self::read($object, $p->container, null);
        if (!$fc instanceof Fieldcollection) {
            return ResolvedValues::notApplicable();
        }
        $values = [];
        foreach ($fc->getItems() as $item) {
            if ($item->getType() === $p->type) {
                $values[] = self::read($item, $p->field, $locale);
            }
        }

        return $values === [] ? ResolvedValues::notApplicable() : new ResolvedValues($values, true);
    }

    private function classification(Concrete $object, FieldPath $p, ?string $locale): ResolvedValues
    {
        $store = self::read($object, $p->container, null);
        if (!$store instanceof Classificationstore) {
            return ResolvedValues::notApplicable();
        }
        $groupId = (int) $p->type;
        $active = $store->getActiveGroups();
        if (empty($active[$groupId])) {
            return ResolvedValues::notApplicable();
        }

        return ResolvedValues::single($store->getLocalizedKeyValue($groupId, (int) $p->field, $locale ?? 'default', true, true));
    }

    private static function read(object $target, string $field, ?string $locale): mixed
    {
        if (method_exists($target, 'get')) {
            return $locale !== null ? $target->get($field, $locale) : $target->get($field);
        }
        $getter = 'get'.ucfirst($field);
        if (method_exists($target, $getter)) {
            return $locale !== null ? $target->$getter($locale) : $target->$getter();
        }

        return null;
    }
}
