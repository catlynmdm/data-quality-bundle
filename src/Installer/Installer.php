<?php

declare(strict_types=1);

namespace Catlyn\DataQualityBundle\Installer;

use Catlyn\DataQualityBundle\Migrations\Version20261211000000;
use Catlyn\DataQualityBundle\Security\UserContext;
use Doctrine\DBAL\Connection;
use Catlyn\Extension\Bundle\Installer\SettingsStoreAwareInstaller;
use Symfony\Component\HttpKernel\Bundle\BundleInterface;

final class Installer extends SettingsStoreAwareInstaller
{
    public const PERMISSIONS = [
        UserContext::PERMISSION_VIEW => 'Data Quality: view scores and dashboard',
        UserContext::PERMISSION_MANAGE => 'Data Quality: manage rules',
    ];

    public function __construct(BundleInterface $bundle, private readonly Connection $db)
    {
        parent::__construct($bundle);
    }

    public function getLastMigrationVersionClassName(): ?string
    {
        return Version20261211000000::class;
    }

    public function install(): void
    {
        Schema::create($this->db);
        self::addPermissions($this->db);
        parent::install();
    }

    public function uninstall(): void
    {
        Schema::drop($this->db);
        $this->db->executeStatement(
            'DELETE FROM users_permission_definitions WHERE `key` IN (?, ?)',
            array_keys(self::PERMISSIONS),
        );
        parent::uninstall();
    }

    public function needsReloadAfterInstall(): bool
    {
        return true;
    }

    public static function addPermissions(Connection $db): void
    {
        foreach (array_keys(self::PERMISSIONS) as $key) {
            $db->executeStatement(
                'INSERT IGNORE INTO users_permission_definitions (`key`, `category`) VALUES (?, ?)',
                [$key, 'Catlyn Data Quality'],
            );
        }
    }
}
