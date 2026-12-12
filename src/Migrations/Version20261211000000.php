<?php

declare(strict_types=1);

namespace Catlyn\DataQualityBundle\Migrations;

use Catlyn\DataQualityBundle\Installer\Installer;
use Catlyn\DataQualityBundle\Installer\Schema;
use Doctrine\DBAL\Schema\Schema as DbalSchema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261211000000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Catlyn Data Quality: initial tables and permissions';
    }

    public function up(DbalSchema $schema): void
    {
        Schema::create($this->connection);
        Installer::addPermissions($this->connection);
    }

    public function down(DbalSchema $schema): void
    {
        Schema::drop($this->connection);
    }

    public function isTransactional(): bool
    {
        return false;
    }
}
