<?php

declare(strict_types=1);

namespace Catlyn\DataQualityBundle;

use Catlyn\DataQualityBundle\Installer\Installer;
use Catlyn\Extension\Bundle\AbstractCatlynBundle;
use Catlyn\Extension\Bundle\Installer\InstallerInterface;
use Catlyn\Extension\Bundle\CatlynBundleAdminClassicInterface;
use Catlyn\Extension\Bundle\Traits\BundleAdminClassicTrait;
use Catlyn\Extension\Bundle\Traits\PackageVersionTrait;

final class CatlynDataQualityBundle extends AbstractCatlynBundle implements CatlynBundleAdminClassicInterface
{
    use BundleAdminClassicTrait;
    use PackageVersionTrait;

    public const ASSET_VERSION = '1.0.2';

    public static function assetVersion(): string
    {
        return self::ASSET_VERSION;
    }

    public function getPath(): string
    {
        return \dirname(__DIR__);
    }

    public function getNiceName(): string
    {
        return 'Catlyn Data Quality';
    }

    public function getDescription(): string
    {
        return 'Weighted data quality rules and scores per object, language and channel.';
    }

    protected function getComposerPackageName(): string
    {
        return 'catlyn/data-quality-bundle';
    }

    public function getInstaller(): ?InstallerInterface
    {
        return $this->container->get(Installer::class);
    }

    public function getJsPaths(): array
    {
        return ['/bundles/catlyndataquality/admin/startup.js?v='.self::ASSET_VERSION];
    }

    public function getCssPaths(): array
    {
        return ['/bundles/catlyndataquality/admin/admin.css?v='.self::ASSET_VERSION];
    }
}
