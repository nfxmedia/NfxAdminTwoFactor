<?php declare(strict_types=1);

namespace Nfx\AdminTwoFactor\Auth;

use Doctrine\DBAL\Connection;
use League\OAuth2\Server\Entities\ClientEntityInterface;
use League\OAuth2\Server\Entities\UserEntityInterface;
use League\OAuth2\Server\Exception\OAuthServerException;
use League\OAuth2\Server\Repositories\UserRepositoryInterface;
use Psr\Log\LoggerInterface;
use Shopware\Core\Framework\Api\OAuth\SymfonyBearerTokenValidator;
use Shopware\Core\System\SystemConfig\SystemConfigService;
use Symfony\Component\DependencyInjection\ParameterBag\ParameterBagInterface;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\Mime\Address;
use Symfony\Component\Mime\Email;

/**
 * Sitzt hinter der normalen Passwortprüfung und greift bei JEDEM Passwort-Login (auch scope=user-verified).
 * Benutzer mit eingerichteter App: Code aus der App. Alle anderen: Code per Mail an die Adresse des Benutzers.
 * Falsche Passwörter lösen weder Mail noch Codeprüfung aus.
 */
class SecondFactorUserRepository implements UserRepositoryInterface
{
    private const MAIL_TTL = 600;
    private const MAIL_RESEND_AFTER = 60;

    private const MAIL_SUBJECT = 'Anmeldecode {code} für {host}';
    private const MAIL_TEXT = "Hallo {name},\n\ndein Code für die Anmeldung im Shop-Backend von {host}: {code}\n\nEr gilt 10 Minuten. Anmeldung von IP {ip}.\nWenn du das nicht warst, ändere bitte sofort dein Passwort und sag uns Bescheid.";

    /** Nur Tabellen und Inline-Stile: Mailprogramme verstehen wenig CSS. Die Platzhalter ersetzt sendMailCode() maskiert. */
    private const MAIL_HTML = <<<'HTML'
        <div style="margin:0;padding:32px 16px;background:#f2f5f8;font-family:-apple-system,BlinkMacSystemFont,'Segoe UI',Roboto,Helvetica,Arial,sans-serif;color:#1a2a3a;">
        <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0"><tr><td align="center">
        <table role="presentation" width="480" cellpadding="0" cellspacing="0" border="0" style="width:100%;max-width:480px;background:#ffffff;border:1px solid #e0e6eb;border-radius:12px;text-align:left;">
        <tr><td style="padding:28px 32px 0;font-size:12px;letter-spacing:1px;text-transform:uppercase;color:#52667a;">{host} · Administration</td></tr>
        <tr><td style="padding:10px 32px 0;font-size:22px;line-height:1.3;font-weight:700;">Dein Anmeldecode</td></tr>
        <tr><td style="padding:12px 32px 0;font-size:15px;line-height:1.5;">Hallo {name}, mit diesem Code schließt du die Anmeldung im Shop-Backend ab.</td></tr>
        <tr><td style="padding:24px 32px 12px;"><div style="padding:18px 0;border-radius:8px;background:#f2f5f8;text-align:center;font-family:Menlo,Consolas,'Courier New',monospace;font-size:34px;line-height:1;font-weight:700;letter-spacing:10px;text-indent:10px;">{code}</div></td></tr>
        <tr><td style="padding:0 32px;font-size:13px;line-height:1.5;color:#52667a;text-align:center;">Gültig für 10 Minuten · Anmeldung von IP {ip}</td></tr>
        <tr><td style="padding:24px 32px 28px;"><div style="padding:14px 16px;border-left:4px solid #e0a800;background:#fff8e1;font-size:14px;line-height:1.5;"><strong>Das warst nicht du?</strong> Dann kennt jemand dein Passwort. Ändere es sofort und sag uns Bescheid.</div></td></tr>
        </table>
        <div style="padding:16px 0 0;font-size:12px;color:#8a9aa8;">Automatische Mail vom zweiten Faktor der Shop-Administration.</div>
        </td></tr></table>
        </div>
        HTML;

    /**
     * Shopware fragt den Benutzer je Anfrage teils zweimal ab (seit 6.7 im Passwort-Grant). Ein Code gilt aber nur
     * einmal, die zweite Abfrage derselben Anfrage darf ihn nicht noch einmal verlangen.
     *
     * @var \WeakMap<\Symfony\Component\HttpFoundation\Request, string>
     */
    private \WeakMap $passed;

    public function __construct(
        private readonly UserRepositoryInterface $inner,
        private readonly RequestStack $requestStack,
        private readonly Connection $connection,
        private readonly MailerInterface $mailer,
        private readonly SystemConfigService $config,
        private readonly ParameterBagInterface $parameters,
        private readonly SymfonyBearerTokenValidator $bearerValidator,
        private readonly LoggerInterface $logger,
        private readonly AttemptLimiter $limiter,
    ) {
        $this->passed = new \WeakMap();
    }

    public function getUserEntityByUserCredentials($username, $password, $grantType, ClientEntityInterface $clientEntity): ?UserEntityInterface
    {
        $user = $this->inner->getUserEntityByUserCredentials($username, $password, $grantType, $clientEntity);
        if ($user === null || $grantType !== 'password') {
            return $user;
        }
        if ($this->env('NFX_2FA_DISABLED') === '1') {
            $this->logger->warning('nfx 2FA: Notschalter aktiv, Anmeldung ohne zweiten Faktor', ['user' => $username]);

            return $user;
        }

        $userId = (string) $user->getIdentifier();
        $request = $this->requestStack->getMainRequest();
        if ($this->confirmsOwnSession($userId) || ($request !== null && ($this->passed[$request] ?? null) === $userId)) {
            return $user;
        }
        $code = trim((string) $request?->request->get('nfx_otp', ''));
        $row = $this->connection->fetchAssociative(
            'SELECT u.email, u.first_name, t.totp_secret, t.totp_last_step, t.mail_code_hash, t.mail_code_expires, t.locked_until
             FROM user u LEFT JOIN nfx_admin_two_factor t ON t.user_id = u.id WHERE u.id = :id',
            ['id' => hex2bin($userId)]
        ) ?: [];

        if (!empty($row['locked_until']) && strtotime($row['locked_until'] . ' UTC') > time()) {
            throw $this->wrongCode('locked');
        }

        if (!empty($row['totp_secret'])) {
            $this->checkTotp($userId, (string) $username, $row, $code);
        } else {
            $this->checkMail($userId, (string) $username, $row, $code);
        }
        if ($request !== null) {
            $this->passed[$request] = $userId;
        }

        return $user;
    }

    private function checkTotp(string $userId, string $username, array $row, string $code): void
    {
        if ($code === '') {
            throw $this->needCode('totp');
        }
        if (!$this->limiter->reserve((string) hex2bin($userId))) {
            throw $this->wrongCode('locked');
        }
        $step = Totp::match((string) $row['totp_secret'], $code, time());
        // Ein Code gilt nur einmal (kein Wiederverwenden eines mitgelesenen Codes). Die Bedingung steht im UPDATE,
        // damit auch zwei gleichzeitige Anfragen mit demselben Code nicht beide durchkommen.
        if ($step === null || $this->connection->executeStatement(
            'UPDATE nfx_admin_two_factor SET totp_last_step = :s, failed_attempts = 0, locked_until = NULL, lock_count = 0 WHERE user_id = :id AND (totp_last_step IS NULL OR totp_last_step < :s)',
            ['s' => $step, 'id' => hex2bin($userId)]
        ) === 0) {
            $this->logger->warning('nfx 2FA: falscher App-Code', ['user' => $username]);
            throw $this->wrongCode($this->lockedAfterFailure($userId, $username) ? 'locked' : 'totp');
        }
        $this->logger->info('nfx 2FA: Anmeldung mit App-Code', ['user' => $username]);
    }

    private function checkMail(string $userId, string $username, array $row, string $code): void
    {
        $expires = empty($row['mail_code_hash']) ? 0 : (int) strtotime($row['mail_code_expires'] . ' UTC');
        $valid = $expires > time();

        if ($code === '') {
            // Ein frischer Code wird nicht sofort ersetzt: kein Mail-Dauerfeuer mit einem gestohlenen Passwort.
            if (!$valid || $expires - self::MAIL_TTL + self::MAIL_RESEND_AFTER <= time()) {
                $this->sendMailCode($userId, $username, $row);
            }
            throw $this->needCode('mail');
        }
        if (!$valid) {
            throw $this->wrongCode('mail-expired');
        }
        if (!$this->limiter->reserve((string) hex2bin($userId))) {
            throw $this->wrongCode('locked');
        }
        // Hash im WHERE: von zwei gleichzeitigen Anfragen mit demselben Code kommt nur eine durch.
        if (!password_verify($code, (string) $row['mail_code_hash']) || $this->connection->executeStatement(
            'UPDATE nfx_admin_two_factor SET mail_code_hash = NULL, mail_code_expires = NULL, failed_attempts = 0, locked_until = NULL, lock_count = 0 WHERE user_id = :id AND mail_code_hash = :h',
            ['id' => hex2bin($userId), 'h' => $row['mail_code_hash']]
        ) === 0) {
            $this->logger->warning('nfx 2FA: falscher Mail-Code', ['user' => $username]);
            throw $this->wrongCode($this->lockedAfterFailure($userId, $username) ? 'locked' : 'mail');
        }
        $this->logger->info('nfx 2FA: Anmeldung mit Mail-Code', ['user' => $username]);
    }

    private function lockedAfterFailure(string $userId, string $username): bool
    {
        $locked = $this->limiter->lockedAfterFailure((string) hex2bin($userId));
        if ($locked) {
            $this->logger->warning('nfx 2FA: zu viele Fehlversuche, Benutzer vorübergehend gesperrt', ['user' => $username]);
        }

        return $locked;
    }

    private function sendMailCode(string $userId, string $username, array $row): void
    {
        if (empty($row['email'])) {
            $this->logger->error('nfx 2FA: Benutzer ohne Mailadresse, Anmeldung abgelehnt', ['user' => $username]);
            throw $this->wrongCode('no-mail');
        }
        // Wie Shopware selbst: kein Versand bei „Mailversand deaktivieren“ oder im Staging-Modus. Ohne Mail keine Anmeldung,
        // aber mit klarer Meldung statt eines Codefelds, zu dem nie eine Mail kommt.
        if ($this->config->getBool('core.mailerSettings.disableDelivery')
            || ($this->config->getBool('core.staging') && $this->stagingDisablesMail())) {
            $this->logger->error('nfx 2FA: Mailversand im Shop abgeschaltet, Anmeldung abgelehnt', ['user' => $username]);
            throw $this->wrongCode('mail-disabled');
        }
        $code = str_pad((string) random_int(0, 999_999), 6, '0', \STR_PAD_LEFT);
        $this->connection->executeStatement(
            'INSERT INTO nfx_admin_two_factor (user_id, mail_code_hash, mail_code_expires) VALUES (:id, :h, :e)
             ON DUPLICATE KEY UPDATE mail_code_hash = :h, mail_code_expires = :e',
            ['id' => hex2bin($userId), 'h' => password_hash($code, \PASSWORD_DEFAULT), 'e' => gmdate('Y-m-d H:i:s', time() + self::MAIL_TTL)]
        );
        $request = $this->requestStack->getMainRequest();
        // Shopname aus APP_URL, nicht aus dem Host-Header der Anfrage: den könnte ein Angreifer frei wählen.
        $host = parse_url((string) $this->env('APP_URL'), \PHP_URL_HOST) ?: ($request?->getHost() ?? 'Shop');
        $ip = $request?->getClientIp() ?? 'unbekannt';
        try {
            // Direkt über den Mailer (dieselbe Versandart wie in den Einstellungen), NICHT über den MailService von Shopware:
            // Der schreibt Mailinhalt und Vorlagendaten ins Ereignisprotokoll (log_entry, var/log), Plugins wie das Mail-Archiv
            // speichern die Mail, und die BCC-Adresse aus den Einstellungen bekäme eine Kopie. Der Code soll nur zum Benutzer.
            $sender = trim($this->config->getString('core.basicInformation.email')) ?: trim($this->config->getString('core.mailerSettings.senderAddress'));
            if ($sender === '') {
                throw new \RuntimeException('keine Absenderadresse in den Einstellungen (Stammdaten oder Mailer)');
            }
            // strtr ersetzt in einem Durchgang: Platzhalter in den Werten (z. B. im Vornamen) bleiben wörtlich.
            $values = ['{name}' => (string) ($row['first_name'] ?: $username), '{host}' => $host, '{code}' => $code, '{ip}' => $ip];
            $html = array_map(static fn (string $v): string => htmlspecialchars($v, \ENT_QUOTES | \ENT_SUBSTITUTE, 'UTF-8'), $values);
            $this->mailer->send((new Email())
                ->from(new Address($sender, $host))
                ->to(new Address((string) $row['email'], $username))
                ->subject(strtr(self::MAIL_SUBJECT, $values))
                ->text(strtr(self::MAIL_TEXT, $values))
                ->html(strtr(self::MAIL_HTML, $html)));
        } catch (\Throwable $e) {
            // Sicher scheitern: ohne zugestellten Code keine Anmeldung, und der Code gilt nicht.
            $this->connection->executeStatement('UPDATE nfx_admin_two_factor SET mail_code_hash = NULL, mail_code_expires = NULL WHERE user_id = :id', ['id' => hex2bin($userId)]);
            $this->logger->error('nfx 2FA: Mail-Code nicht versendet, Anmeldung abgelehnt', ['user' => $username, 'error' => $e->getMessage()]);
            throw $this->wrongCode('mail-failed');
        }
        $this->logger->info('nfx 2FA: Mail-Code verschickt', ['user' => $username]);
    }

    /** shopware.staging.mailing.disable_delivery (Standard true); als Parameter nicht in jeder Shopware-Version garantiert. */
    private function stagingDisablesMail(): bool
    {
        $key = 'shopware.staging.mailing.disable_delivery';

        return !$this->parameters->has($key) || (bool) $this->parameters->get($key);
    }

    /**
     * „Passwort bestätigen“ im Backend (scope=user-verified) braucht keinen neuen Code, aber nur mit gültigem
     * Zugriffstoken DESSELBEN Benutzers. Ohne Token (z. B. direkt von außen) gilt die normale Codepflicht,
     * sonst wäre das ein Weg am zweiten Faktor vorbei: ein user-verified-Token ist ein volles Admin-Token.
     */
    private function confirmsOwnSession(string $userId): bool
    {
        $request = $this->requestStack->getMainRequest();
        if ($request === null || !str_contains((string) $request->request->get('scope', ''), 'user-verified')
            || !str_starts_with((string) $request->headers->get('Authorization', ''), 'Bearer ')) {
            return false;
        }
        $probe = $request->duplicate();
        try {
            $this->bearerValidator->validateAuthorization($probe);
        } catch (\Throwable) {
            return false;
        }

        return $probe->attributes->get('oauth_user_id') === $userId;
    }

    private function needCode(string $kind): OAuthServerException
    {
        return new OAuthServerException('Zweiter Faktor erforderlich', 1010, 'nfx-otp-' . $kind, 401, 'nfx-otp-' . $kind);
    }

    private function wrongCode(string $kind): OAuthServerException
    {
        return new OAuthServerException('Code falsch oder abgelaufen', 1011, 'nfx-otp-wrong', 401, 'nfx-otp-wrong-' . $kind);
    }

    private function env(string $key): ?string
    {
        $v = $_SERVER[$key] ?? $_ENV[$key] ?? getenv($key);

        return $v === false || $v === null ? null : (string) $v;
    }
}
