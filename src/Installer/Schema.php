<?php

declare(strict_types=1);

namespace Catlyn\DataQualityBundle\Installer;

use Doctrine\DBAL\Connection;

/**
 * Plain SQL so the installer and the migration share one definition. Every statement is idempotent.
 */
final class Schema
{
    public const TABLES = [
        'catlyn_dq_failure',
        'catlyn_dq_score',
        'catlyn_dq_rule',
        'catlyn_dq_snapshot',
        'catlyn_dq_audit',
        'catlyn_dq_profile',
    ];

    public static function statements(): array
    {
        return [
            <<<'SQL'
CREATE TABLE IF NOT EXISTS catlyn_dq_profile (
    id INT UNSIGNED AUTO_INCREMENT NOT NULL,
    name VARCHAR(190) NOT NULL,
    class_id VARCHAR(50) NOT NULL,
    description VARCHAR(1000) NOT NULL DEFAULT '',
    locales TEXT NULL,
    pass_threshold DECIMAL(5,2) NOT NULL DEFAULT 80.00,
    block_publish TINYINT(1) NOT NULL DEFAULT 0,
    publish_threshold DECIMAL(5,2) NULL,
    use_fallback TINYINT(1) NOT NULL DEFAULT 0,
    active TINYINT(1) NOT NULL DEFAULT 1,
    created_at INT UNSIGNED NOT NULL DEFAULT 0,
    updated_at INT UNSIGNED NOT NULL DEFAULT 0,
    rules_changed_at INT UNSIGNED NOT NULL DEFAULT 0,
    PRIMARY KEY (id),
    KEY idx_class (class_id, active)
) DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci ENGINE=InnoDB
SQL,
            <<<'SQL'
CREATE TABLE IF NOT EXISTS catlyn_dq_rule (
    id INT UNSIGNED AUTO_INCREMENT NOT NULL,
    profile_id INT UNSIGNED NOT NULL,
    name VARCHAR(190) NOT NULL,
    field_path VARCHAR(255) NOT NULL DEFAULT '',
    type VARCHAR(64) NOT NULL,
    options MEDIUMTEXT NULL,
    weight DECIMAL(9,3) NOT NULL DEFAULT 10.000,
    blocking TINYINT(1) NOT NULL DEFAULT 0,
    locale_scope VARCHAR(8) NOT NULL DEFAULT 'auto',
    locales TEXT NULL,
    message VARCHAR(500) NULL,
    active TINYINT(1) NOT NULL DEFAULT 1,
    sort_order INT NOT NULL DEFAULT 0,
    created_at INT UNSIGNED NOT NULL DEFAULT 0,
    updated_at INT UNSIGNED NOT NULL DEFAULT 0,
    PRIMARY KEY (id),
    KEY idx_profile (profile_id, sort_order),
    CONSTRAINT fk_catlyn_dq_rule_profile FOREIGN KEY (profile_id) REFERENCES catlyn_dq_profile (id) ON DELETE CASCADE
) DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci ENGINE=InnoDB
SQL,
            <<<'SQL'
CREATE TABLE IF NOT EXISTS catlyn_dq_score (
    profile_id INT UNSIGNED NOT NULL,
    object_id INT UNSIGNED NOT NULL,
    locale VARCHAR(16) NOT NULL DEFAULT '',
    score DECIMAL(5,2) NOT NULL,
    passed_weight DECIMAL(12,4) NOT NULL DEFAULT 0,
    total_weight DECIMAL(12,4) NOT NULL DEFAULT 0,
    failed_rules SMALLINT UNSIGNED NOT NULL DEFAULT 0,
    blocking_failures SMALLINT UNSIGNED NOT NULL DEFAULT 0,
    passed TINYINT(1) NOT NULL DEFAULT 0,
    stale TINYINT(1) NOT NULL DEFAULT 0,
    calculated_at INT UNSIGNED NOT NULL,
    PRIMARY KEY (profile_id, object_id, locale),
    KEY idx_score (profile_id, locale, score),
    KEY idx_stale (profile_id, stale),
    KEY idx_object (object_id),
    CONSTRAINT fk_catlyn_dq_score_profile FOREIGN KEY (profile_id) REFERENCES catlyn_dq_profile (id) ON DELETE CASCADE
) DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci ENGINE=InnoDB
SQL,
            <<<'SQL'
CREATE TABLE IF NOT EXISTS catlyn_dq_failure (
    id BIGINT UNSIGNED AUTO_INCREMENT NOT NULL,
    profile_id INT UNSIGNED NOT NULL,
    object_id INT UNSIGNED NOT NULL,
    rule_id INT UNSIGNED NOT NULL,
    locale VARCHAR(16) NOT NULL DEFAULT '',
    ratio DECIMAL(5,4) NOT NULL DEFAULT 0,
    message VARCHAR(1000) NOT NULL DEFAULT '',
    PRIMARY KEY (id),
    KEY idx_object (object_id, profile_id),
    KEY idx_rule (profile_id, rule_id),
    CONSTRAINT fk_catlyn_dq_failure_rule FOREIGN KEY (rule_id) REFERENCES catlyn_dq_rule (id) ON DELETE CASCADE,
    CONSTRAINT fk_catlyn_dq_failure_profile FOREIGN KEY (profile_id) REFERENCES catlyn_dq_profile (id) ON DELETE CASCADE
) DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci ENGINE=InnoDB
SQL,
            <<<'SQL'
CREATE TABLE IF NOT EXISTS catlyn_dq_snapshot (
    profile_id INT UNSIGNED NOT NULL,
    day DATE NOT NULL,
    avg_score DECIMAL(5,2) NOT NULL,
    objects INT UNSIGNED NOT NULL,
    passing INT UNSIGNED NOT NULL,
    PRIMARY KEY (profile_id, day),
    CONSTRAINT fk_catlyn_dq_snapshot_profile FOREIGN KEY (profile_id) REFERENCES catlyn_dq_profile (id) ON DELETE CASCADE
) DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci ENGINE=InnoDB
SQL,
            <<<'SQL'
CREATE TABLE IF NOT EXISTS catlyn_dq_audit (
    id BIGINT UNSIGNED AUTO_INCREMENT NOT NULL,
    created_at INT UNSIGNED NOT NULL,
    user_id INT UNSIGNED NULL,
    user_name VARCHAR(190) NOT NULL DEFAULT '',
    action VARCHAR(32) NOT NULL,
    entity VARCHAR(32) NOT NULL,
    entity_id INT UNSIGNED NULL,
    profile_id INT UNSIGNED NULL,
    summary VARCHAR(500) NOT NULL DEFAULT '',
    payload MEDIUMTEXT NULL,
    PRIMARY KEY (id),
    KEY idx_created (created_at),
    KEY idx_profile (profile_id, created_at)
) DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci ENGINE=InnoDB
SQL,
        ];
    }

    public static function create(Connection $db): void
    {
        foreach (self::statements() as $sql) {
            $db->executeStatement($sql);
        }
    }

    public static function drop(Connection $db): void
    {
        $db->executeStatement('SET FOREIGN_KEY_CHECKS = 0');
        try {
            foreach (self::TABLES as $table) {
                $db->executeStatement('DROP TABLE IF EXISTS '.$table);
            }
        } finally {
            $db->executeStatement('SET FOREIGN_KEY_CHECKS = 1');
        }
    }
}
