<?php declare(strict_types=1);

namespace Nfx\AdminTwoFactor\Auth;

use Doctrine\DBAL\Connection;

/**
 * Fehlversuche je Benutzer: falsche Codes bei der Anmeldung und falsche Passwörter in der Profilkarte, ein gemeinsamer Zähler.
 * Nach MAX_FAILED Fehlversuchen ist der Benutzer LOCK_SECONDS gesperrt. Alle Benutzer-IDs hier sind binär.
 *
 * Gezählt wird VOR der Prüfung, in einem einzigen UPDATE: Auch viele gleichzeitige Anfragen kommen nicht über die Grenze.
 * Dasselbe UPDATE setzt beim letzten erlaubten Versuch die Sperre. So gibt es nie einen vollen Zähler ohne Sperrzeit,
 * auch wenn eine Anfrage nach dem Zählen abbricht.
 */
final class AttemptLimiter
{
    public const MAX_FAILED = 5;
    public const LOCK_SECONDS = 900;

    public function __construct(private readonly Connection $connection)
    {
    }

    /**
     * Reserviert einen Versuch. false: Der Benutzer ist gesperrt, der Versuch darf nicht geprüft werden.
     */
    public function reserve(string $userId): bool
    {
        $this->connection->executeStatement('INSERT IGNORE INTO nfx_admin_two_factor (user_id) VALUES (:id)', ['id' => $userId]);

        // MySQL wertet SET von links nach rechts aus: locked_until sieht noch den alten Zähler.
        // Ein voller Zähler nach abgelaufener Sperre beginnt wieder bei 1.
        return $this->connection->executeStatement(
            'UPDATE nfx_admin_two_factor
             SET locked_until = IF(IF(failed_attempts >= :max, 0, failed_attempts) + 1 >= :max, :until, NULL),
                 failed_attempts = IF(failed_attempts >= :max, 0, failed_attempts) + 1
             WHERE user_id = :id AND (locked_until IS NULL OR locked_until <= :now)',
            [
                'id' => $userId,
                'max' => self::MAX_FAILED,
                'now' => gmdate('Y-m-d H:i:s'),
                'until' => gmdate('Y-m-d H:i:s', time() + self::LOCK_SECONDS),
            ]
        ) > 0;
    }

    /**
     * Der reservierte Versuch war richtig, zählt aber nicht als Anmeldung (Passwort in der Profilkarte): Versuch zurückgeben.
     * Den Zähler auf 0 setzt nur eine erfolgreiche Anmeldung, sonst ließe er sich über das Profil zurücksetzen.
     */
    public function refund(string $userId): void
    {
        $this->connection->executeStatement(
            'UPDATE nfx_admin_two_factor
             SET locked_until = IF(failed_attempts - 1 >= :max, locked_until, NULL),
                 failed_attempts = failed_attempts - 1
             WHERE user_id = :id AND failed_attempts > 0',
            ['id' => $userId, 'max' => self::MAX_FAILED]
        );
    }

    public function isLocked(string $userId): bool
    {
        $until = $this->connection->fetchOne('SELECT locked_until FROM nfx_admin_two_factor WHERE user_id = :id', ['id' => $userId]);

        return \is_string($until) && strtotime($until . ' UTC') > time();
    }

    /**
     * Nach einem Fehlversuch: Hat er die Sperre ausgelöst? Dann gilt auch kein offener Mail-Code mehr.
     */
    public function lockedAfterFailure(string $userId): bool
    {
        if (!$this->isLocked($userId)) {
            return false;
        }
        $this->connection->executeStatement(
            'UPDATE nfx_admin_two_factor SET mail_code_hash = NULL, mail_code_expires = NULL WHERE user_id = :id',
            ['id' => $userId]
        );

        return true;
    }
}
