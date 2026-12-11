<?php declare(strict_types=1);

namespace Nfx\AdminTwoFactor\Auth;

use Doctrine\DBAL\Connection;
use Psr\Log\LoggerInterface;
use Shopware\Core\System\SystemConfig\SystemConfigService;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\Mime\Address;
use Symfony\Component\Mime\Email;

/**
 * Fehlversuche je Benutzer: falsche Codes bei der Anmeldung und falsche Passwörter in der Profilkarte, ein gemeinsamer Zähler.
 * Nach MAX_FAILED Fehlversuchen ist der Benutzer gesperrt. Alle Benutzer-IDs hier sind binär.
 *
 * Die Sperre wächst: erst LOCK_SECONDS, dann bei jeder weiteren Sperre doppelt so lang, höchstens LOCK_MAX_SECONDS.
 * Erst eine erfolgreiche Anmeldung setzt das zurück. Mit immer gleichen 15 Minuten wären 480 Versuche am Tag möglich,
 * über Monate eine echte Trefferchance. An der Obergrenze bleiben 5 Versuche am Tag. Bei jeder Sperre bekommt der
 * Benutzer eine Mail: Wer falsche Codes schickt, kennt schon das Passwort.
 *
 * Gezählt wird VOR der Prüfung, in einem einzigen UPDATE: Auch viele gleichzeitige Anfragen kommen nicht über die Grenze.
 * Dasselbe UPDATE setzt beim letzten erlaubten Versuch die Sperre. So gibt es nie einen vollen Zähler ohne Sperrzeit,
 * auch wenn eine Anfrage nach dem Zählen abbricht.
 */
final class AttemptLimiter
{
    public const MAX_FAILED = 5;
    public const LOCK_SECONDS = 900;
    public const LOCK_MAX_SECONDS = 86400;

    public function __construct(
        private readonly Connection $connection,
        private readonly MailerInterface $mailer,
        private readonly SystemConfigService $config,
        private readonly LoggerInterface $logger,
    ) {
    }

    /**
     * Reserviert einen Versuch. false: Der Benutzer ist gesperrt, der Versuch darf nicht geprüft werden.
     */
    public function reserve(string $userId): bool
    {
        $this->connection->executeStatement('INSERT IGNORE INTO nfx_admin_two_factor (user_id) VALUES (:id)', ['id' => $userId]);

        // MySQL wertet SET von links nach rechts aus: locked_until und lock_count sehen noch den alten Zähler.
        // Ein voller Zähler nach abgelaufener Sperre beginnt wieder bei 1.
        // Die Zahlen stehen als Zahlen im SQL: LEAST() mit gebundenen Werten würde sie als Text vergleichen.
        $hitsLimit = sprintf('IF(failed_attempts >= %1$d, 0, failed_attempts) + 1 >= %1$d', self::MAX_FAILED);

        return $this->connection->executeStatement(
            sprintf(
                'UPDATE nfx_admin_two_factor
                 SET locked_until = IF(%1$s, DATE_ADD(:now, INTERVAL LEAST(%2$d * POW(2, LEAST(lock_count, 20)), %3$d) SECOND), NULL),
                     lock_count = lock_count + IF(%1$s, 1, 0),
                     failed_attempts = IF(failed_attempts >= %4$d, 0, failed_attempts) + 1
                 WHERE user_id = :id AND (locked_until IS NULL OR locked_until <= :now)',
                $hitsLimit, self::LOCK_SECONDS, self::LOCK_MAX_SECONDS, self::MAX_FAILED
            ),
            ['id' => $userId, 'now' => gmdate('Y-m-d H:i:s')]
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
                 lock_count = lock_count - IF(failed_attempts >= :max AND lock_count > 0, 1, 0),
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
     * Nach einem Fehlversuch: Hat er die Sperre ausgelöst? Dann gilt auch kein offener Mail-Code mehr,
     * und der Benutzer bekommt eine Mail (eine je Sperre, auch bei vielen gleichzeitigen Anfragen).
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
        if ($this->connection->executeStatement(
            'UPDATE nfx_admin_two_factor SET lock_notified = locked_until WHERE user_id = :id AND locked_until IS NOT NULL AND NOT (lock_notified <=> locked_until)',
            ['id' => $userId]
        ) > 0) {
            $this->notify($userId);
        }

        return true;
    }

    /** Scheitert diese Mail, bleibt die Sperre trotzdem bestehen: Die Mail ist ein Hinweis, kein Teil der Prüfung. */
    private function notify(string $userId): void
    {
        $row = $this->connection->fetchAssociative(
            'SELECT u.username, u.email, u.first_name, t.locked_until FROM user u JOIN nfx_admin_two_factor t ON t.user_id = u.id WHERE u.id = :id',
            ['id' => $userId]
        );
        try {
            $sender = trim($this->config->getString('core.basicInformation.email')) ?: trim($this->config->getString('core.mailerSettings.senderAddress'));
            if ($row === false || empty($row['email']) || $sender === '' || $this->config->getBool('core.mailerSettings.disableDelivery')) {
                return;
            }
            $minutes = (int) max(1, round((strtotime($row['locked_until'] . ' UTC') - time()) / 60));
            $host = parse_url((string) ($_SERVER['APP_URL'] ?? ''), \PHP_URL_HOST) ?: 'Shop';
            $values = [
                '{name}' => (string) ($row['first_name'] ?: $row['username']),
                '{host}' => $host,
                '{duration}' => $minutes < 120 ? $minutes . ' Minuten' : round($minutes / 60) . ' Stunden',
            ];
            $text = "Hallo {name},\n\nbei deinem Konto im Shop-Backend von {host} gab es zu viele Fehlversuche beim zweiten Faktor.\nDie Anmeldung ist jetzt für {duration} gesperrt.\n\nWarst du das selbst? Dann warte, bis die Sperre endet.\n\nWarst du das nicht? Dann kennt jemand dein Passwort. Ändere es über „Passwort vergessen“ auf der Login-Seite und sag uns Bescheid.";
            $this->mailer->send((new Email())
                ->from(new Address($sender, $host))
                ->to(new Address((string) $row['email'], (string) $row['username']))
                ->subject(strtr('Anmeldung gesperrt bei {host}', $values))
                ->text(strtr($text, $values))
                ->html('<div style="font-family:-apple-system,BlinkMacSystemFont,\'Segoe UI\',Roboto,Helvetica,Arial,sans-serif;font-size:15px;line-height:1.5;color:#1a2a3a;">'
                    . nl2br(htmlspecialchars(strtr($text, $values), \ENT_QUOTES | \ENT_SUBSTITUTE, 'UTF-8')) . '</div>'));
        } catch (\Throwable $e) {
            $this->logger->error('nfx 2FA: Mail zur Sperre nicht versendet', ['user' => $row['username'] ?? null, 'error' => $e->getMessage()]);
        }
    }
}
