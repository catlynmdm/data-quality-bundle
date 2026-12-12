<?php

declare(strict_types=1);

namespace Catlyn\DataQualityBundle\Model;

final class Rule
{
    public const SCOPE_AUTO = 'auto';
    public const SCOPE_EACH = 'each';
    public const SCOPE_NONE = 'none';

    public ?int $id = null;
    public int $profileId = 0;
    public string $name = '';
    public string $fieldPath = '';
    public string $type = '';
    public array $options = [];
    public float $weight = 10.0;
    public bool $blocking = false;
    public string $localeScope = self::SCOPE_AUTO;
    /** @var string[] limits a localized rule to these locales */
    public array $locales = [];
    public ?string $message = null;
    public bool $active = true;
    public int $sortOrder = 0;
    public int $createdAt = 0;
    public int $updatedAt = 0;

    public static function fromRow(array $row): self
    {
        $r = new self();
        $r->id = (int) $row['id'];
        $r->profileId = (int) $row['profile_id'];
        $r->name = (string) $row['name'];
        $r->fieldPath = (string) $row['field_path'];
        $r->type = (string) $row['type'];
        $r->options = Json::decodeMap($row['options'] ?? null);
        $r->weight = (float) $row['weight'];
        $r->blocking = (bool) $row['blocking'];
        $r->localeScope = (string) $row['locale_scope'];
        $r->locales = Json::decodeList($row['locales'] ?? null);
        $r->message = ($row['message'] ?? '') !== '' ? (string) $row['message'] : null;
        $r->active = (bool) $row['active'];
        $r->sortOrder = (int) $row['sort_order'];
        $r->createdAt = (int) $row['created_at'];
        $r->updatedAt = (int) $row['updated_at'];

        return $r;
    }

    public function toRow(): array
    {
        return [
            'profile_id' => $this->profileId,
            'name' => $this->name,
            'field_path' => $this->fieldPath,
            'type' => $this->type,
            'options' => Json::encode($this->options),
            'weight' => $this->weight,
            'blocking' => (int) $this->blocking,
            'locale_scope' => $this->localeScope,
            'locales' => Json::encode(array_values($this->locales)),
            'message' => $this->message,
            'active' => (int) $this->active,
            'sort_order' => $this->sortOrder,
            'created_at' => $this->createdAt,
            'updated_at' => $this->updatedAt,
        ];
    }

    public static function fromArray(array $data, ?self $into = null): self
    {
        $r = $into ?? new self();
        $r->name = trim((string) ($data['name'] ?? $r->name));
        $r->fieldPath = trim((string) ($data['fieldPath'] ?? $r->fieldPath));
        $r->type = (string) ($data['type'] ?? $r->type);
        $r->options = is_array($data['options'] ?? null) ? $data['options'] : $r->options;
        $r->weight = isset($data['weight']) ? (float) $data['weight'] : $r->weight;
        $r->blocking = isset($data['blocking']) ? (bool) $data['blocking'] : $r->blocking;
        $r->localeScope = (string) ($data['localeScope'] ?? $r->localeScope);
        $r->locales = is_array($data['locales'] ?? null) ? array_values(array_map('strval', $data['locales'])) : $r->locales;
        if (array_key_exists('message', $data)) {
            $msg = trim((string) $data['message']);
            $r->message = $msg !== '' ? $msg : null;
        }
        $r->active = isset($data['active']) ? (bool) $data['active'] : $r->active;

        return $r;
    }

    public function toArray(): array
    {
        return [
            'id' => $this->id,
            'profileId' => $this->profileId,
            'name' => $this->name,
            'fieldPath' => $this->fieldPath,
            'type' => $this->type,
            'options' => $this->options ?: new \stdClass(),
            'weight' => $this->weight,
            'blocking' => $this->blocking,
            'localeScope' => $this->localeScope,
            'locales' => $this->locales,
            'message' => $this->message,
            'active' => $this->active,
            'sortOrder' => $this->sortOrder,
        ];
    }
}
