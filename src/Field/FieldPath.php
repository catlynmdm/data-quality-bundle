<?php

declare(strict_types=1);

namespace Catlyn\DataQualityBundle\Field;

/**
 * Field path syntax:
 *   name                               plain or localized field
 *   brick:{brickField}.{Type}.{field}  object brick field
 *   collection:{field}.{Type}.{field}  field collection field (all items)
 *   classification:{field}.{groupId}.{keyId}
 */
final class FieldPath
{
    public const KIND_FIELD = 'field';
    public const KIND_BRICK = 'brick';
    public const KIND_COLLECTION = 'collection';
    public const KIND_CLASSIFICATION = 'classification';

    private function __construct(
        public readonly string $kind,
        public readonly string $container,
        public readonly string $type,
        public readonly string $field,
    ) {
    }

    public static function parse(string $path): self
    {
        $path = trim($path);
        if (preg_match('/^(brick|collection|classification):([A-Za-z0-9_]+)\.([A-Za-z0-9_]+)\.([A-Za-z0-9_]+)$/', $path, $m)) {
            return new self($m[1], $m[2], $m[3], $m[4]);
        }

        return new self(self::KIND_FIELD, '', '', $path);
    }

    public static function isValidSyntax(string $path): bool
    {
        return (bool) preg_match('/^(?:[A-Za-z0-9_]+|(?:brick|collection|classification):[A-Za-z0-9_]+\.[A-Za-z0-9_]+\.[A-Za-z0-9_]+)$/', trim($path));
    }

    public function toString(): string
    {
        return $this->kind === self::KIND_FIELD ? $this->field : sprintf('%s:%s.%s.%s', $this->kind, $this->container, $this->type, $this->field);
    }
}
