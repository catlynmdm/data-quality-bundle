<?php

declare(strict_types=1);

namespace Catlyn\DataQualityBundle\Service;

use Catlyn\DataQualityBundle\I18n\Texts;
use Catlyn\DataQualityBundle\Model\Profile;
use Catlyn\DataQualityBundle\Repository\ProfileRepository;
use Doctrine\DBAL\Connection;
use Catlyn\Model\DataObject\ClassDefinition;

/**
 * Moves profiles and rules between environments as JSON (dev → staging → prod).
 * Classes are matched by name, profiles by class + name.
 */
class ConfigTransfer
{
    public const FORMAT = 'catlyn-data-quality/1';

    public function __construct(
        private readonly ProfileRepository $profiles,
        private readonly ProfileManager $manager,
        private readonly Connection $db,
    ) {
    }

    /** @param int[]|null $profileIds */
    public function export(?array $profileIds = null): array
    {
        $out = [];
        foreach ($this->profiles->findAll() as $profile) {
            if ($profileIds !== null && !in_array($profile->id, $profileIds, true)) {
                continue;
            }
            $data = $profile->toArray();
            $data['className'] = ClassDefinition::getById($profile->classId)?->getName();
            unset($data['id'], $data['createdAt'], $data['updatedAt'], $data['rulesChangedAt'], $data['totalWeight']);
            $data['rules'] = array_map(static function (array $r) {
                unset($r['id'], $r['profileId']);

                return $r;
            }, $data['rules']);
            $out[] = $data;
        }

        return ['format' => self::FORMAT, 'exportedAt' => date(DATE_ATOM), 'profiles' => $out];
    }

    /** @return array{created: int, updated: int} */
    public function import(array $payload): array
    {
        if (($payload['format'] ?? null) !== self::FORMAT || !is_array($payload['profiles'] ?? null)) {
            throw new ValidationFailed(['file' => Texts::t('This file is not a Data Quality export. Export it again from the source system.')]);
        }

        return $this->db->transactional(function () use ($payload): array {
            $created = 0;
            $updated = 0;
            foreach ($payload['profiles'] as $i => $data) {
                $class = isset($data['className']) ? ClassDefinition::getByName((string) $data['className']) : null;
                $class ??= isset($data['classId']) ? ClassDefinition::getById((string) $data['classId']) : null;
                if (!$class) {
                    throw new ValidationFailed(["profiles.$i" => Texts::t('Class "{class}" does not exist here. Create it first, then import again.', ['{class}' => $data['className'] ?? $data['classId'] ?? '?'])]);
                }
                $data['classId'] = $class->getId();
                $existing = $this->findByName((string) $class->getId(), (string) ($data['name'] ?? ''));
                if ($existing) {
                    foreach ($existing->rules as $rule) {
                        $this->manager->deleteRule($existing, $rule);
                    }
                    $existing->rules = [];
                    $profile = $this->manager->saveProfile($data, $existing);
                    ++$updated;
                } else {
                    $profile = $this->manager->saveProfile($data);
                    ++$created;
                }
                $this->manager->addRules($profile, array_values((array) ($data['rules'] ?? [])));
            }

            return ['created' => $created, 'updated' => $updated];
        });
    }

    private function findByName(string $classId, string $name): ?Profile
    {
        foreach ($this->profiles->findAll() as $p) {
            if ($p->classId === $classId && mb_strtolower($p->name) === mb_strtolower($name)) {
                return $p;
            }
        }

        return null;
    }
}
