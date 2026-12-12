<?php

declare(strict_types=1);

namespace Catlyn\DataQualityBundle\Model;

/**
 * A quality profile is a set of weighted rules for one class, e.g. "Web shop" or "Amazon".
 */
final class Profile
{
    public ?int $id = null;
    public string $name = '';
    public string $classId = '';
    public string $description = '';
    /** @var string[] empty means all valid languages */
    public array $locales = [];
    public float $passThreshold = 80.0;
    public bool $blockPublish = false;
    public ?float $publishThreshold = null;
    public bool $useFallbackLanguages = false;
    public bool $active = true;
    public int $createdAt = 0;
    public int $updatedAt = 0;
    public int $rulesChangedAt = 0;

    /** @var Rule[] */
    public array $rules = [];

    public static function fromRow(array $row): self
    {
        $p = new self();
        $p->id = (int) $row['id'];
        $p->name = (string) $row['name'];
        $p->classId = (string) $row['class_id'];
        $p->description = (string) ($row['description'] ?? '');
        $p->locales = Json::decodeList($row['locales'] ?? null);
        $p->passThreshold = (float) $row['pass_threshold'];
        $p->blockPublish = (bool) $row['block_publish'];
        $p->publishThreshold = $row['publish_threshold'] !== null ? (float) $row['publish_threshold'] : null;
        $p->useFallbackLanguages = (bool) $row['use_fallback'];
        $p->active = (bool) $row['active'];
        $p->createdAt = (int) $row['created_at'];
        $p->updatedAt = (int) $row['updated_at'];
        $p->rulesChangedAt = (int) $row['rules_changed_at'];

        return $p;
    }

    public function toRow(): array
    {
        return [
            'name' => $this->name,
            'class_id' => $this->classId,
            'description' => $this->description,
            'locales' => Json::encode(array_values($this->locales)),
            'pass_threshold' => $this->passThreshold,
            'block_publish' => (int) $this->blockPublish,
            'publish_threshold' => $this->publishThreshold,
            'use_fallback' => (int) $this->useFallbackLanguages,
            'active' => (int) $this->active,
            'created_at' => $this->createdAt,
            'updated_at' => $this->updatedAt,
            'rules_changed_at' => $this->rulesChangedAt,
        ];
    }

    /** @return Rule[] */
    public function getActiveRules(): array
    {
        return array_values(array_filter($this->rules, static fn (Rule $r) => $r->active));
    }

    public function getTotalWeight(): float
    {
        return array_sum(array_map(static fn (Rule $r) => $r->weight, $this->getActiveRules()));
    }

    public function toArray(): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'classId' => $this->classId,
            'description' => $this->description,
            'locales' => $this->locales,
            'passThreshold' => $this->passThreshold,
            'blockPublish' => $this->blockPublish,
            'publishThreshold' => $this->publishThreshold,
            'useFallbackLanguages' => $this->useFallbackLanguages,
            'active' => $this->active,
            'createdAt' => $this->createdAt,
            'updatedAt' => $this->updatedAt,
            'rulesChangedAt' => $this->rulesChangedAt,
            'totalWeight' => round($this->getTotalWeight(), 3),
            'rules' => array_map(static fn (Rule $r) => $r->toArray(), $this->rules),
        ];
    }
}
