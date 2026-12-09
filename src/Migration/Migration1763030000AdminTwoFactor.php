<?php declare(strict_types=1);

namespace Nfx\AdminTwoFactor\Migration;

use Doctrine\DBAL\Connection;
use Shopware\Core\Framework\Migration\MigrationStep;

/**
 * Eigene Tabelle statt Custom Field am Benutzer: Custom Fields kann jeder Admin über die API lesen,
 * dann könnte ein Admin das App-Geheimnis eines anderen abgreifen.
 */
class Migration1763030000AdminTwoFactor extends MigrationStep
{
    public function getCreationTimestamp(): int
    {
        return 1763030000;
    }

    public function update(Connection $connection): void
    {
        $connection->executeStatement('
            CREATE TABLE IF NOT EXISTS `nfx_admin_two_factor` (
                `user_id` BINARY(16) NOT NULL,
                `totp_secret` VARCHAR(64) NULL,
                `totp_last_step` BIGINT NULL,
                `mail_code_hash` VARCHAR(255) NULL,
                `mail_code_expires` DATETIME(3) NULL,
                `mail_code_attempts` INT NOT NULL DEFAULT 0,
                PRIMARY KEY (`user_id`),
                CONSTRAINT `fk.nfx_admin_two_factor.user_id` FOREIGN KEY (`user_id`) REFERENCES `user` (`id`) ON DELETE CASCADE
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
        ');
    }

    public function updateDestructive(Connection $connection): void
    {
    }
}
