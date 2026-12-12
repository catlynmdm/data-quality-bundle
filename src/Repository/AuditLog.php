<?php

declare(strict_types=1);

namespace Catlyn\DataQualityBundle\Repository;

use Catlyn\DataQualityBundle\Model\Json;
use Catlyn\DataQualityBundle\Security\UserContext;
use Doctrine\DBAL\Connection;

/**
 * Who changed which profile or rule, and when.
 */
class AuditLog
{
    public function __construct(
        private readonly Connection $db,
        private readonly UserContext $users,
    ) {
    }

    public function log(string $action, string $entity, ?int $entityId, ?int $profileId, string $summary, array $payload = []): void
    {
        $user = $this->users->getUser();
        $this->db->insert('catlyn_dq_audit', [
            'created_at' => time(),
            'user_id' => $user?->getId(),
            'user_name' => $user ? (string) $user->getName() : (PHP_SAPI === 'cli' ? 'console' : 'system'),
            'action' => $action,
            'entity' => $entity,
            'entity_id' => $entityId,
            'profile_id' => $profileId,
            'summary' => mb_substr($summary, 0, 500),
            'payload' => $payload ? Json::encode($payload) : null,
        ]);
    }

    public function list(?int $profileId, int $page, int $limit = 50): array
    {
        $limit = max(1, min(200, $limit));
        $offset = max(0, ($page - 1) * $limit);
        $where = $profileId ? 'WHERE profile_id = ?' : '';
        $params = $profileId ? [$profileId] : [];
        $total = (int) $this->db->fetchOne("SELECT COUNT(*) FROM catlyn_dq_audit $where", $params);
        $rows = $this->db->fetchAllAssociative(
            "SELECT id, created_at, user_name, action, entity, entity_id, profile_id, summary FROM catlyn_dq_audit $where ORDER BY id DESC LIMIT $limit OFFSET $offset",
            $params,
        );

        return [
            'total' => $total,
            'page' => $page,
            'items' => array_map(static fn ($r) => [
                'id' => (int) $r['id'], 'createdAt' => (int) $r['created_at'], 'user' => $r['user_name'],
                'action' => $r['action'], 'entity' => $r['entity'], 'entityId' => $r['entity_id'] !== null ? (int) $r['entity_id'] : null,
                'profileId' => $r['profile_id'] !== null ? (int) $r['profile_id'] : null, 'summary' => $r['summary'],
            ], $rows),
        ];
    }
}
