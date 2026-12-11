<?php declare(strict_types=1);

namespace Nfx\AdminTwoFactor\Migration;

use Doctrine\DBAL\Connection;
use Shopware\Core\Framework\Migration\MigrationStep;

/**
 * Wachsende Sperre: `lock_count` zählt die Sperren seit der letzten erfolgreichen Anmeldung,
 * `lock_notified` merkt, für welche Sperre der Benutzer schon eine Mail bekommen hat.
 */
class Migration1765410000LockEscalation extends MigrationStep
{
    public function getCreationTimestamp(): int
    {
        return 1765410000;
    }

    public function update(Connection $connection): void
    {
        if (!$this->columnExists($connection, 'nfx_admin_two_factor', 'lock_count')) {
            $connection->executeStatement('ALTER TABLE `nfx_admin_two_factor` ADD COLUMN `lock_count` INT NOT NULL DEFAULT 0, ADD COLUMN `lock_notified` DATETIME(3) NULL');
        }
    }

    public function updateDestructive(Connection $connection): void
    {
    }
}
