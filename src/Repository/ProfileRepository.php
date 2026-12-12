<?php

declare(strict_types=1);

namespace Catlyn\DataQualityBundle\Repository;

use Catlyn\DataQualityBundle\Model\Profile;
use Catlyn\DataQualityBundle\Model\Rule;
use Doctrine\DBAL\Connection;

class ProfileRepository
{
    // short-lived so long-running workers pick up rule changes
    private const CACHE_TTL = 30;

    /** @var array<string,array{0:int,1:Profile[]}> */
    private array $byClass = [];

    public function __construct(private readonly Connection $db)
    {
    }

    /** @return Profile[] */
    public function findAll(): array
    {
        $rows = $this->db->fetchAllAssociative('SELECT * FROM catlyn_dq_profile ORDER BY class_id, name');

        return $this->hydrate($rows);
    }

    public function find(int $id): ?Profile
    {
        $row = $this->db->fetchAssociative('SELECT * FROM catlyn_dq_profile WHERE id = ?', [$id]);

        return $row ? $this->hydrate([$row])[0] : null;
    }

    /** @return Profile[] active profiles for a class, cached for the request */
    public function findActiveForClass(string $classId): array
    {
        $cached = $this->byClass[$classId] ?? null;
        if ($cached === null || $cached[0] < time() - self::CACHE_TTL) {
            $rows = $this->db->fetchAllAssociative('SELECT * FROM catlyn_dq_profile WHERE class_id = ? AND active = 1 ORDER BY name', [$classId]);
            $this->byClass[$classId] = $cached = [time(), $this->hydrate($rows)];
        }

        return $cached[1];
    }

    /** @return string[] class IDs that have at least one active profile */
    public function getClassIdsWithProfiles(): array
    {
        return $this->db->fetchFirstColumn('SELECT DISTINCT class_id FROM catlyn_dq_profile WHERE active = 1');
    }

    public function save(Profile $profile): void
    {
        $now = time();
        $profile->updatedAt = $now;
        if ($profile->id === null) {
            $profile->createdAt = $now;
            $profile->rulesChangedAt = $now;
            $this->db->insert('catlyn_dq_profile', $profile->toRow());
            $profile->id = (int) $this->db->lastInsertId();
        } else {
            $this->db->update('catlyn_dq_profile', $profile->toRow(), ['id' => $profile->id]);
        }
        $this->clearCache();
    }

    public function delete(Profile $profile): void
    {
        if ($profile->id !== null) {
            $this->db->delete('catlyn_dq_profile', ['id' => $profile->id]);
        }
        $this->clearCache();
    }

    public function findRule(int $id): ?Rule
    {
        $row = $this->db->fetchAssociative('SELECT * FROM catlyn_dq_rule WHERE id = ?', [$id]);

        return $row ? Rule::fromRow($row) : null;
    }

    public function saveRule(Rule $rule): void
    {
        $now = time();
        $rule->updatedAt = $now;
        if ($rule->id === null) {
            $rule->createdAt = $now;
            if ($rule->sortOrder === 0) {
                $rule->sortOrder = 1 + (int) $this->db->fetchOne('SELECT COALESCE(MAX(sort_order), 0) FROM catlyn_dq_rule WHERE profile_id = ?', [$rule->profileId]);
            }
            $this->db->insert('catlyn_dq_rule', $rule->toRow());
            $rule->id = (int) $this->db->lastInsertId();
        } else {
            $this->db->update('catlyn_dq_rule', $rule->toRow(), ['id' => $rule->id]);
        }
        $this->touchRules($rule->profileId);
    }

    public function deleteRule(Rule $rule): void
    {
        if ($rule->id !== null) {
            $this->db->delete('catlyn_dq_rule', ['id' => $rule->id]);
            $this->touchRules($rule->profileId);
        }
    }

    /** @param int[] $orderedIds */
    public function reorderRules(int $profileId, array $orderedIds): void
    {
        $this->db->transactional(function () use ($profileId, $orderedIds): void {
            foreach (array_values($orderedIds) as $i => $id) {
                $this->db->update('catlyn_dq_rule', ['sort_order' => $i + 1], ['id' => (int) $id, 'profile_id' => $profileId]);
            }
        });
        $this->clearCache();
    }

    /** Scale active rule weights so they add up to 100. */
    public function normalizeWeights(Profile $profile): void
    {
        $total = $profile->getTotalWeight();
        if ($total <= 0) {
            return;
        }
        $rules = $profile->getActiveRules();
        $assigned = 0.0;
        foreach ($rules as $i => $rule) {
            $rule->weight = $i === count($rules) - 1
                ? round(100 - $assigned, 3)
                : round($rule->weight / $total * 100, 3);
            $assigned += $rule->weight;
        }
        $this->db->transactional(function () use ($rules): void {
            foreach ($rules as $rule) {
                $this->db->update('catlyn_dq_rule', ['weight' => $rule->weight, 'updated_at' => time()], ['id' => $rule->id]);
            }
        });
        $this->touchRules((int) $profile->id);
    }

    public function clearCache(): void
    {
        $this->byClass = [];
    }

    private function touchRules(int $profileId): void
    {
        $this->db->update('catlyn_dq_profile', ['rules_changed_at' => time()], ['id' => $profileId]);
        $this->clearCache();
    }

    /** @return Profile[] */
    private function hydrate(array $rows): array
    {
        if ($rows === []) {
            return [];
        }
        $profiles = [];
        foreach ($rows as $row) {
            $p = Profile::fromRow($row);
            $profiles[$p->id] = $p;
        }
        $ruleRows = $this->db->fetchAllAssociative(
            'SELECT * FROM catlyn_dq_rule WHERE profile_id IN (?) ORDER BY sort_order, id',
            [array_keys($profiles)],
            [\Doctrine\DBAL\ArrayParameterType::INTEGER],
        );
        foreach ($ruleRows as $row) {
            $rule = Rule::fromRow($row);
            $profiles[$rule->profileId]->rules[] = $rule;
        }

        return array_values($profiles);
    }
}
