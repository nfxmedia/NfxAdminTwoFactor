<?php declare(strict_types=1);

namespace Nfx\AdminTwoFactor\Auth;

use Doctrine\DBAL\Connection;
use League\OAuth2\Server\Entities\ClientEntityInterface;
use League\OAuth2\Server\Entities\UserEntityInterface;
use League\OAuth2\Server\Exception\OAuthServerException;
use League\OAuth2\Server\Repositories\UserRepositoryInterface;
use Psr\Log\LoggerInterface;
use Shopware\Core\Content\Mail\Service\AbstractMailService;
use Shopware\Core\Framework\Api\OAuth\SymfonyBearerTokenValidator;
use Shopware\Core\Framework\Context;
use Symfony\Component\HttpFoundation\RequestStack;

/**
 * Sitzt hinter der normalen Passwortprüfung und greift bei JEDEM Passwort-Login (auch scope=user-verified).
 * Benutzer mit eingerichteter App: Code aus der App. Alle anderen: Code per Mail an die Adresse des Benutzers.
 * Falsche Passwörter lösen weder Mail noch Codeprüfung aus.
 */
class SecondFactorUserRepository implements UserRepositoryInterface
{
    private const MAIL_TTL = 600;
    private const MAIL_MAX_ATTEMPTS = 5;

    public function __construct(
        private readonly UserRepositoryInterface $inner,
        private readonly RequestStack $requestStack,
        private readonly Connection $connection,
        private readonly AbstractMailService $mailService,
        private readonly SymfonyBearerTokenValidator $bearerValidator,
        private readonly LoggerInterface $logger,
    ) {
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
        if ($this->confirmsOwnSession($userId)) {
            return $user;
        }
        $code = trim((string) $this->requestStack->getMainRequest()?->request->get('nfx_otp', ''));
        $row = $this->connection->fetchAssociative(
            'SELECT u.email, u.first_name, t.totp_secret, t.totp_last_step, t.mail_code_hash, t.mail_code_expires, t.mail_code_attempts
             FROM user u LEFT JOIN nfx_admin_two_factor t ON t.user_id = u.id WHERE u.id = :id',
            ['id' => hex2bin($userId)]
        ) ?: [];

        if (!empty($row['totp_secret'])) {
            return $this->checkTotp($user, $userId, (string) $username, $row, $code);
        }

        return $this->checkMail($user, $userId, (string) $username, $row, $code);
    }

    private function checkTotp(UserEntityInterface $user, string $userId, string $username, array $row, string $code): ?UserEntityInterface
    {
        if ($code === '') {
            throw $this->needCode('totp');
        }
        $step = Totp::match((string) $row['totp_secret'], $code, time());
        // Ein Code gilt nur einmal (kein Wiederverwenden eines mitgelesenen Codes).
        if ($step === null || ($row['totp_last_step'] !== null && $step <= (int) $row['totp_last_step'])) {
            $this->logger->warning('nfx 2FA: falscher App-Code', ['user' => $username]);
            throw $this->wrongCode('totp');
        }
        $this->connection->executeStatement('UPDATE nfx_admin_two_factor SET totp_last_step = :s WHERE user_id = :id', ['s' => $step, 'id' => hex2bin($userId)]);
        $this->logger->info('nfx 2FA: Anmeldung mit App-Code', ['user' => $username]);

        return $user;
    }

    private function checkMail(UserEntityInterface $user, string $userId, string $username, array $row, string $code): ?UserEntityInterface
    {
        $valid = !empty($row['mail_code_hash']) && strtotime((string) $row['mail_code_expires'] . ' UTC') > time()
            && (int) $row['mail_code_attempts'] < self::MAIL_MAX_ATTEMPTS;

        if ($code === '') {
            $this->sendMailCode($userId, $username, $row);
            throw $this->needCode('mail');
        }
        if (!$valid) {
            throw $this->wrongCode('mail-expired');
        }
        if (!password_verify($code, (string) $row['mail_code_hash'])) {
            $this->connection->executeStatement('UPDATE nfx_admin_two_factor SET mail_code_attempts = mail_code_attempts + 1 WHERE user_id = :id', ['id' => hex2bin($userId)]);
            $this->logger->warning('nfx 2FA: falscher Mail-Code', ['user' => $username]);
            throw $this->wrongCode('mail');
        }
        $this->connection->executeStatement('UPDATE nfx_admin_two_factor SET mail_code_hash = NULL, mail_code_expires = NULL, mail_code_attempts = 0 WHERE user_id = :id', ['id' => hex2bin($userId)]);
        $this->logger->info('nfx 2FA: Anmeldung mit Mail-Code', ['user' => $username]);

        return $user;
    }

    private function sendMailCode(string $userId, string $username, array $row): void
    {
        if (empty($row['email'])) {
            $this->logger->error('nfx 2FA: Benutzer ohne Mailadresse, Anmeldung abgelehnt', ['user' => $username]);
            throw $this->wrongCode('no-mail');
        }
        $code = str_pad((string) random_int(0, 999_999), 6, '0', \STR_PAD_LEFT);
        $this->connection->executeStatement(
            'INSERT INTO nfx_admin_two_factor (user_id, mail_code_hash, mail_code_expires, mail_code_attempts) VALUES (:id, :h, :e, 0)
             ON DUPLICATE KEY UPDATE mail_code_hash = :h, mail_code_expires = :e, mail_code_attempts = 0',
            ['id' => hex2bin($userId), 'h' => password_hash($code, \PASSWORD_DEFAULT), 'e' => gmdate('Y-m-d H:i:s', time() + self::MAIL_TTL)]
        );
        $request = $this->requestStack->getMainRequest();
        $host = $request?->getHost() ?? 'Shop';
        $ip = $request?->getClientIp() ?? 'unbekannt';
        $text = sprintf(
            "Hallo %s,\n\ndein Code für die Anmeldung im Shop-Backend von %s: %s\n\nEr gilt 10 Minuten. Anmeldung von IP %s.\nWenn du das nicht warst, ändere bitte sofort dein Passwort und sag uns Bescheid.",
            $row['first_name'] ?: $username, $host, $code, $ip
        );
        try {
            $this->mailService->send([
                'recipients' => [$row['email'] => $username],
                'senderName' => $host,
                'salesChannelId' => null,
                'subject' => sprintf('Anmeldecode %s für %s', $code, $host),
                'contentPlain' => $text,
                'contentHtml' => nl2br(htmlspecialchars($text)),
            ], Context::createDefaultContext());
        } catch (\Throwable $e) {
            // Sicher scheitern: ohne zugestellten Code keine Anmeldung.
            $this->logger->error('nfx 2FA: Mail-Code nicht versendet, Anmeldung abgelehnt', ['user' => $username, 'error' => $e->getMessage()]);
            throw $this->wrongCode('mail-failed');
        }
        $this->logger->info('nfx 2FA: Mail-Code verschickt', ['user' => $username]);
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
