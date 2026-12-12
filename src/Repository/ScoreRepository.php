<?php

declare(strict_types=1);

namespace Catlyn\DataQualityBundle\Repository;

use Catlyn\DataQualityBundle\Engine\Evaluation;
use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;

class ScoreRepository
{
    private const INSERT_CHUNK = 500;

    public function __construct(private readonly Connection $db)
    {
    }

    public function save(Evaluation $evaluation): void
    {
        $this->saveMany([$evaluation]);
    }

    /** @param Evaluation[] $evaluations */
    public function saveMany(array $evaluations): void
    {
        if ($evaluations === []) {
            return;
        }
        $scoreRows = [];
        $failureRows = [];
        $keys = [];
        foreach ($evaluations as $e) {
            $pid = (int) $e->profile->id;
            $keys[$pid][] = $e->objectId;
            $failed = count($e->failedResults());
            $blocking = count($e->blockingFailures());
            $scoreRows[] = [$pid, $e->objectId, '', $e->score, $e->passedWeight, $e->totalWeight, $failed, $blocking, (int) $e->passes(), $e->calculatedAt];
            foreach ($e->localeScores as $locale => $score) {
                $scoreRows[] = [$pid, $e->objectId, (string) $locale, $score, 0, 0, 0, 0, (int) ($score >= $e->profile->passThreshold), $e->calculatedAt];
            }
            foreach ($e->failedResults() as $r) {
                foreach ($r->failures ?: [['locale' => null, 'message' => '']] as $f) {
                    $failureRows[] = [$pid, $e->objectId, (int) $r->rule->id, (string) ($f['locale'] ?? ''), round($r->ratio, 4), mb_substr((string) $f['message'], 0, 1000)];
                }
            }
        }

        $this->db->transactional(function () use ($scoreRows, $failureRows, $keys): void {
            foreach ($keys as $pid => $ids) {
                $this->db->executeStatement(
                    'DELETE FROM catlyn_dq_failure WHERE profile_id = ? AND object_id IN (?)',
                    [$pid, $ids],
                    [\Doctrine\DBAL\ParameterType::INTEGER, ArrayParameterType::INTEGER],
                );
                // drop locale rows of locales that were removed from the profile
                $this->db->executeStatement(
                    'DELETE FROM catlyn_dq_score WHERE profile_id = ? AND object_id IN (?)',
                    [$pid, $ids],
                    [\Doctrine\DBAL\ParameterType::INTEGER, ArrayParameterType::INTEGER],
                );
            }
            foreach (array_chunk($scoreRows, self::INSERT_CHUNK) as $chunk) {
                $this->multiInsert('catlyn_dq_score', [
                    'profile_id', 'object_id', 'locale', 'score', 'passed_weight', 'total_weight',
                    'failed_rules', 'blocking_failures', 'passed', 'calculated_at',
                ], $chunk);
            }
            foreach (array_chunk($failureRows, self::INSERT_CHUNK) as $chunk) {
                $this->multiInsert('catlyn_dq_failure', ['profile_id', 'object_id', 'rule_id', 'locale', 'ratio', 'message'], $chunk);
            }
        });
    }

    public function deleteForObject(int $objectId): void
    {
        $this->db->executeStatement('DELETE FROM catlyn_dq_failure WHERE object_id = ?', [$objectId]);
        $this->db->executeStatement('DELETE FROM catlyn_dq_score WHERE object_id = ?', [$objectId]);
    }

    public function markStale(int $profileId): int
    {
        return (int) $this->db->executeStatement('UPDATE catlyn_dq_score SET stale = 1 WHERE profile_id = ? AND stale = 0', [$profileId]);
    }

    /** @return array<int,array> overall score rows of an object keyed by profile */
    public function scoresForObject(int $objectId): array
    {
        $rows = $this->db->fetchAllAssociative("SELECT * FROM catlyn_dq_score WHERE object_id = ? AND locale = ''", [$objectId]);

        return array_column($rows, null, 'profile_id');
    }

    /** @return array<int,array> quick stats for every profile */
    public function overview(): array
    {
        $rows = $this->db->fetchAllAssociative(
            "SELECT profile_id, COUNT(*) AS objects, AVG(score) AS avg_score, SUM(passed) AS passing, SUM(stale) AS stale
             FROM catlyn_dq_score WHERE locale = '' GROUP BY profile_id",
        );
        $out = [];
        foreach ($rows as $r) {
            $out[(int) $r['profile_id']] = [
                'objects' => (int) $r['objects'], 'avgScore' => round((float) $r['avg_score'], 1),
                'passing' => (int) $r['passing'], 'stale' => (int) $r['stale'],
            ];
        }

        return $out;
    }

    /** Recently modified object IDs of a class, for rule previews. */
    public function sampleObjectIds(string $classId, int $limit = 25): array
    {
        return array_map('intval', $this->db->fetchFirstColumn(
            "SELECT id FROM objects WHERE classId = ? AND type IN ('object', 'variant') ORDER BY modificationDate DESC LIMIT ".max(1, min(100, $limit)),
            [$classId],
        ));
    }

    /** Object picker for rule tests: search by ID, key or path. */
    public function searchObjects(string $classId, string $q, int $limit = 20): array
    {
        $limit = max(1, min(50, $limit));
        $params = [$classId];
        $where = "classId = ? AND type IN ('object', 'variant')";
        $q = trim($q);
        if ($q !== '') {
            $like = '%'.addcslashes($q, '%_\\').'%';
            $where .= ctype_digit($q) ? ' AND (id = ? OR `key` LIKE ?)' : ' AND (`key` LIKE ? OR `path` LIKE ?)';
            array_push($params, ctype_digit($q) ? (int) $q : $like, $like);
        }
        $rows = $this->db->fetchAllAssociative(
            "SELECT id, `key`, `path`, published FROM objects WHERE $where ORDER BY modificationDate DESC LIMIT $limit",
            $params,
        );

        return array_map(static fn ($r) => [
            'id' => (int) $r['id'], 'key' => (string) $r['key'], 'path' => $r['path'].$r['key'], 'published' => (bool) $r['published'],
        ], $rows);
    }

    public function summary(int $profileId, string $classId, float $threshold): array
    {
        $row = $this->db->fetchAssociative(
            "SELECT COUNT(*) AS objects, COALESCE(AVG(score), 0) AS avg_score, COALESCE(SUM(passed), 0) AS passing,
                    COALESCE(SUM(stale), 0) AS stale, COALESCE(SUM(score >= 100), 0) AS perfect,
                    COALESCE(SUM(blocking_failures > 0), 0) AS blocked, MAX(calculated_at) AS last_run
             FROM catlyn_dq_score WHERE profile_id = ? AND locale = ''",
            [$profileId],
        ) ?: [];

        return [
            'objects' => (int) ($row['objects'] ?? 0),
            'avgScore' => round((float) ($row['avg_score'] ?? 0), 1),
            'passing' => (int) ($row['passing'] ?? 0),
            'perfect' => (int) ($row['perfect'] ?? 0),
            'blocked' => (int) ($row['blocked'] ?? 0),
            'stale' => (int) ($row['stale'] ?? 0),
            'unscored' => $this->countUnscored($profileId, $classId),
            'lastRun' => isset($row['last_run']) ? (int) $row['last_run'] : null,
            'threshold' => $threshold,
        ];
    }

    public function countUnscored(int $profileId, string $classId): int
    {
        return (int) $this->db->fetchOne(
            "SELECT COUNT(*) FROM objects o
             LEFT JOIN catlyn_dq_score s ON s.object_id = o.id AND s.profile_id = ? AND s.locale = ''
             WHERE o.classId = ? AND o.type IN ('object', 'variant') AND s.object_id IS NULL",
            [$profileId, $classId],
        );
    }

    /** Buckets: 0-49, 50-79, 80-99, 100. */
    public function distribution(int $profileId): array
    {
        $row = $this->db->fetchAssociative(
            "SELECT COALESCE(SUM(score < 50), 0) AS b0, COALESCE(SUM(score >= 50 AND score < 80), 0) AS b1,
                    COALESCE(SUM(score >= 80 AND score < 100), 0) AS b2, COALESCE(SUM(score >= 100), 0) AS b3
             FROM catlyn_dq_score WHERE profile_id = ? AND locale = ''",
            [$profileId],
        ) ?: [];

        return [
            ['label' => 'Poor (0–49)', 'key' => 'poor', 'count' => (int) ($row['b0'] ?? 0)],
            ['label' => 'Fair (50–79)', 'key' => 'fair', 'count' => (int) ($row['b1'] ?? 0)],
            ['label' => 'Good (80–99)', 'key' => 'good', 'count' => (int) ($row['b2'] ?? 0)],
            ['label' => 'Complete (100)', 'key' => 'complete', 'count' => (int) ($row['b3'] ?? 0)],
        ];
    }

    public function localeAverages(int $profileId): array
    {
        $rows = $this->db->fetchAllAssociative(
            "SELECT locale, AVG(score) AS avg_score, COUNT(*) AS objects FROM catlyn_dq_score
             WHERE profile_id = ? AND locale <> '' GROUP BY locale ORDER BY locale",
            [$profileId],
        );

        return array_map(static fn ($r) => ['locale' => $r['locale'], 'avgScore' => round((float) $r['avg_score'], 1), 'objects' => (int) $r['objects']], $rows);
    }

    public function topFailingRules(int $profileId, int $limit = 10): array
    {
        $rows = $this->db->fetchAllAssociative(
            'SELECT f.rule_id, r.name, r.field_path, r.type, r.weight, r.blocking, COUNT(DISTINCT f.object_id) AS objects
             FROM catlyn_dq_failure f INNER JOIN catlyn_dq_rule r ON r.id = f.rule_id
             WHERE f.profile_id = ? GROUP BY f.rule_id, r.name, r.field_path, r.type, r.weight, r.blocking
             ORDER BY objects DESC LIMIT '.max(1, min(100, $limit)),
            [$profileId],
        );

        return array_map(static fn ($r) => [
            'ruleId' => (int) $r['rule_id'], 'name' => $r['name'], 'fieldPath' => $r['field_path'], 'type' => $r['type'],
            'weight' => (float) $r['weight'], 'blocking' => (bool) $r['blocking'], 'objects' => (int) $r['objects'],
        ], $rows);
    }

    /**
     * @param array{q?: string, min?: float|null, max?: float|null, ruleId?: int|null, locale?: string, status?: string} $filters
     */
    public function listObjects(int $profileId, array $filters, int $page, int $limit, string $sort = 'score', string $dir = 'asc'): array
    {
        $where = ['s.profile_id = :pid', 's.locale = :locale'];
        $params = ['pid' => $profileId, 'locale' => (string) ($filters['locale'] ?? '')];
        if (($filters['q'] ?? '') !== '') {
            $q = (string) $filters['q'];
            if (ctype_digit($q)) {
                $where[] = '(o.id = :qid OR o.`key` LIKE :q)';
                $params['qid'] = (int) $q;
            } else {
                $where[] = '(o.`key` LIKE :q OR o.`path` LIKE :q)';
            }
            $params['q'] = '%'.addcslashes($q, '%_\\').'%';
        }
        if (isset($filters['min']) && $filters['min'] !== null) {
            $where[] = 's.score >= :min';
            $params['min'] = (float) $filters['min'];
        }
        if (isset($filters['max']) && $filters['max'] !== null) {
            $where[] = 's.score <= :max';
            $params['max'] = (float) $filters['max'];
        }
        if (!empty($filters['ruleId'])) {
            $where[] = 'EXISTS (SELECT 1 FROM catlyn_dq_failure f WHERE f.profile_id = s.profile_id AND f.object_id = s.object_id AND f.rule_id = :rid)';
            $params['rid'] = (int) $filters['ruleId'];
        }
        match ($filters['status'] ?? '') {
            'passing' => $where[] = 's.passed = 1',
            'failing' => $where[] = 's.passed = 0',
            'blocked' => $where[] = 's.blocking_failures > 0',
            'stale' => $where[] = 's.stale = 1',
            default => null,
        };

        $sortColumn = ['score' => 's.score', 'key' => 'o.`key`', 'id' => 'o.id', 'calculated' => 's.calculated_at', 'failed' => 's.failed_rules', 'modified' => 'o.modificationDate'][$sort] ?? 's.score';
        $dir = strtolower($dir) === 'desc' ? 'DESC' : 'ASC';
        $whereSql = implode(' AND ', $where);
        $from = 'FROM catlyn_dq_score s INNER JOIN objects o ON o.id = s.object_id';

        $total = (int) $this->db->fetchOne("SELECT COUNT(*) $from WHERE $whereSql", $params);
        $limit = max(1, min(200, $limit));
        $offset = max(0, ($page - 1) * $limit);
        $rows = $this->db->fetchAllAssociative(
            "SELECT s.object_id, s.score, s.failed_rules, s.blocking_failures, s.passed, s.stale, s.calculated_at,
                    o.`key` AS okey, o.`path` AS opath, o.published, o.type AS otype, o.modificationDate
             $from WHERE $whereSql ORDER BY $sortColumn $dir, s.object_id ASC LIMIT $limit OFFSET $offset",
            $params,
        );

        return [
            'total' => $total,
            'page' => $page,
            'limit' => $limit,
            'items' => array_map(static fn ($r) => [
                'id' => (int) $r['object_id'],
                'key' => (string) $r['okey'],
                'path' => (string) $r['opath'].$r['okey'],
                'published' => (bool) $r['published'],
                'type' => (string) $r['otype'],
                'score' => (float) $r['score'],
                'failedRules' => (int) $r['failed_rules'],
                'blockingFailures' => (int) $r['blocking_failures'],
                'passed' => (bool) $r['passed'],
                'stale' => (bool) $r['stale'],
                'calculatedAt' => (int) $r['calculated_at'],
                'modifiedAt' => (int) $r['modificationDate'],
            ], $rows),
        ];
    }

    public function failuresForObject(int $objectId, int $profileId): array
    {
        return $this->db->fetchAllAssociative(
            'SELECT rule_id, locale, ratio, message FROM catlyn_dq_failure WHERE object_id = ? AND profile_id = ? ORDER BY rule_id, locale',
            [$objectId, $profileId],
        );
    }

    /** @return iterable<array> */
    public function exportRows(int $profileId): iterable
    {
        $lastId = 0;
        do {
            $rows = $this->db->fetchAllAssociative(
                "SELECT s.object_id, o.`path`, o.`key`, o.published, s.score, s.passed, s.failed_rules, s.blocking_failures, s.stale, s.calculated_at,
                        (SELECT GROUP_CONCAT(DISTINCT r.name ORDER BY r.sort_order SEPARATOR ' | ') FROM catlyn_dq_failure f
                         INNER JOIN catlyn_dq_rule r ON r.id = f.rule_id WHERE f.profile_id = s.profile_id AND f.object_id = s.object_id) AS failing
                 FROM catlyn_dq_score s INNER JOIN objects o ON o.id = s.object_id
                 WHERE s.profile_id = ? AND s.locale = '' AND s.object_id > ? ORDER BY s.object_id LIMIT 1000",
                [$profileId, $lastId],
            );
            foreach ($rows as $row) {
                $lastId = (int) $row['object_id'];
                yield $row;
            }
        } while (count($rows) === 1000);
    }

    public function recordSnapshot(int $profileId, ?string $day = null): void
    {
        $day ??= date('Y-m-d');
        $this->db->executeStatement(
            "INSERT INTO catlyn_dq_snapshot (profile_id, day, avg_score, objects, passing)
             SELECT ?, ?, COALESCE(AVG(score), 0), COUNT(*), COALESCE(SUM(passed), 0) FROM catlyn_dq_score WHERE profile_id = ? AND locale = ''
             ON DUPLICATE KEY UPDATE avg_score = VALUES(avg_score), objects = VALUES(objects), passing = VALUES(passing)",
            [$profileId, $day, $profileId],
        );
    }

    public function snapshots(int $profileId, int $days = 90): array
    {
        $rows = $this->db->fetchAllAssociative(
            'SELECT day, avg_score, objects, passing FROM catlyn_dq_snapshot WHERE profile_id = ? AND day >= ? ORDER BY day',
            [$profileId, date('Y-m-d', strtotime(sprintf('-%d days', $days)))],
        );

        return array_map(static fn ($r) => [
            'day' => $r['day'], 'avgScore' => (float) $r['avg_score'], 'objects' => (int) $r['objects'], 'passing' => (int) $r['passing'],
        ], $rows);
    }

    public function pruneSnapshots(int $retentionDays): int
    {
        return (int) $this->db->executeStatement('DELETE FROM catlyn_dq_snapshot WHERE day < ?', [date('Y-m-d', strtotime(sprintf('-%d days', $retentionDays)))]);
    }

    /** IDs of objects of a class, in pages, cheap on memory. */
    public function objectIdsForClass(string $classId, int $afterId, int $limit, bool $onlyStaleOrMissing = false, ?int $profileId = null): array
    {
        if ($onlyStaleOrMissing && $profileId !== null) {
            return array_map('intval', $this->db->fetchFirstColumn(
                "SELECT o.id FROM objects o
                 LEFT JOIN catlyn_dq_score s ON s.object_id = o.id AND s.profile_id = ? AND s.locale = ''
                 WHERE o.classId = ? AND o.type IN ('object', 'variant') AND o.id > ? AND (s.object_id IS NULL OR s.stale = 1)
                 ORDER BY o.id LIMIT ".max(1, $limit),
                [$profileId, $classId, $afterId],
            ));
        }

        return array_map('intval', $this->db->fetchFirstColumn(
            "SELECT id FROM objects WHERE classId = ? AND type IN ('object', 'variant') AND id > ? ORDER BY id LIMIT ".max(1, $limit),
            [$classId, $afterId],
        ));
    }

    public function countObjectsForClass(string $classId): int
    {
        return (int) $this->db->fetchOne("SELECT COUNT(*) FROM objects WHERE classId = ? AND type IN ('object', 'variant')", [$classId]);
    }

    private function multiInsert(string $table, array $columns, array $rows): void
    {
        if ($rows === []) {
            return;
        }
        $placeholder = '('.implode(', ', array_fill(0, count($columns), '?')).')';
        $sql = sprintf('INSERT INTO %s (%s) VALUES %s', $table, implode(', ', $columns), implode(', ', array_fill(0, count($rows), $placeholder)));
        $this->db->executeStatement($sql, array_merge(...array_map('array_values', $rows)));
    }
}
