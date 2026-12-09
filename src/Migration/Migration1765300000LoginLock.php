<?php declare(strict_types=1);

namespace Nfx\AdminTwoFactor\Migration;

use Doctrine\DBAL\Connection;
use Shopware\Core\Framework\Migration\MigrationStep;

/**
 * Zähler und Sperre für falsche Codes (App und Mail gemeinsam). `mail_code_attempts` aus 0.2.0 bleibt stehen, wird aber nicht mehr benutzt.
 */
class Migration1765300000LoginLock extends MigrationStep
{
    public function getCreationTimestamp(): int
    {
        return 1765300000;
    }

    public function update(Connection $connection): void
    {
        if (!$this->columnExists($connection, 'nfx_admin_two_factor', 'failed_attempts')) {
            $connection->executeStatement('ALTER TABLE `nfx_admin_two_factor` ADD COLUMN `failed_attempts` INT NOT NULL DEFAULT 0, ADD COLUMN `locked_until` DATETIME(3) NULL');
        }
    }

    public function updateDestructive(Connection $connection): void
    {
    }
}
